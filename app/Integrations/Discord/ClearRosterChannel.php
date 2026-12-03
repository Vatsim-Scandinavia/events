<?php

namespace App\Integrations\Discord;

use App\Integrations\ConnectionFailed;
use App\Integrations\Integrations;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Clears one Event's Roster channel through the bot, for its latest Occurrence that has ended
 * since the channel was last cleared. Only messages posted before that Occurrence ended are
 * deleted, so whatever is said afterwards, about the next date, stays, however late the job
 * runs. Pinned messages and the Roster message always stay.
 *
 * Deleting is never undone, so a job that stops halfway picks up where it left off when it's
 * tried again, by the queue or the next sweep.
 */
class ClearRosterChannel implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Messages younger than this can be bulk-deleted; Discord allows 14 days, less a margin. */
    private const int BulkDeletableHours = 14 * 24 - 1;

    public int $tries = 5;

    /** Discord is down or rate-limiting: wait longer each time. */
    public array $backoff = [10, 60, 300, 900];

    /** Old messages are deleted one at a time, so a busy channel takes a while. */
    public int $timeout = 300;

    public int $uniqueFor = 900;

    public function __construct(
        public int $eventId,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->eventId;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("discord-clearing-{$this->eventId}"))->dontRelease()->expireAfter($this->timeout + 60)];
    }

    /**
     * @throws ConnectionFailed to try again later
     */
    public function handle(): void
    {
        $discord = app(Discord::class);
        $feature = $discord->feature('clearing');

        if (! $feature instanceof ClearRosterChannels || ! $feature->isOn()) {
            return;
        }

        $message = RosterMessage::query()->where('event_id', $this->eventId)->first();
        $event = Event::query()->find($this->eventId);

        if ($message === null || $event === null || $message->webhook === null || $message->channel_id === null) {
            return;
        }

        $through = $feature->dueThrough($message, $event);

        if ($through === null) {
            return;
        }

        $token = (string) app(Integrations::class)->configuration($discord)->get('bot_token');

        if ($token === '') {
            $message->update(['clearing_failure' => 'Enter the bot token on the Discord integration first.']);

            return;
        }

        try {
            $this->clear(new Bot($token), $message->channel_id, $through, $message->message_id);
        } catch (BotRefused $refused) {
            $message->update(['clearing_failure' => $refused->getMessage()]);

            return;
        } catch (ConnectionFailed $failed) {
            $message->update(['clearing_failure' => $failed->getMessage()]);

            throw $failed;
        }

        $message->update(['cleared_through' => $through, 'clearing_failure' => null]);
    }

    /**
     * Pages back through the channel from the moment the Occurrence ended, deleting as it goes.
     *
     * @throws ConnectionFailed
     * @throws BotRefused
     */
    private function clear(Bot $bot, string $channelId, CarbonImmutable $through, ?string $rosterMessageId): void
    {
        $before = Bot::idAt($through);

        do {
            $page = $bot->messagesBefore($channelId, $before);

            if ($page === []) {
                return;
            }

            $before = $page[array_key_last($page)]['id'];

            $doomed = collect($page)
                ->reject(fn (array $message) => $message['pinned'] || $message['id'] === $rosterMessageId)
                ->pluck('id');

            [$young, $old] = $doomed->partition(fn (string $id) => Bot::postedAt($id)->isAfter(now()->subHours(self::BulkDeletableHours)));

            $this->deleteYoung($bot, $channelId, $young->values()->all());

            foreach ($old as $messageId) {
                $bot->delete($channelId, $messageId);
            }
        } while (count($page) === Bot::PageSize);
    }

    /**
     * Discord's bulk delete takes at least two messages.
     *
     * @param  list<string>  $messageIds
     *
     * @throws ConnectionFailed
     * @throws BotRefused
     */
    private function deleteYoung(Bot $bot, string $channelId, array $messageIds): void
    {
        if (count($messageIds) === 1) {
            $bot->delete($channelId, $messageIds[0]);

            return;
        }

        if ($messageIds !== []) {
            $bot->bulkDelete($channelId, $messageIds);
        }
    }
}
