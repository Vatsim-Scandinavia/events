<?php

namespace App\Jobs\Discord;

use App\Exceptions\ConnectionFailed;
use App\Exceptions\Discord\BotRefused;
use App\Models\Discord\RosterMessage;
use App\Models\Event;
use App\Services\Integrations\Discord\Bot;
use App\Services\Integrations\Discord\ClearRosterChannels;
use App\Services\Integrations\Discord\Discord;
use App\Services\Integrations\Integrations;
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
 * tried again, by the queue or the next sweep. What it learns is only saved while the Event
 * still posts in the channel it cleared, so a webhook changed meanwhile is watched afresh.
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

        $sharing = $feature->sharingEvent($message);

        if ($sharing !== null) {
            $name = $sharing->event->name ?? "deleted event {$sharing->event_id}";
            $this->refused($message, "The channel is also the roster channel of {$name}. Give each event a channel of its own.");

            return;
        }

        $token = (string) app(Integrations::class)->configuration($discord)->get('bot_token');

        if ($token === '') {
            $this->refused($message, 'Enter the bot token on the Discord integration first.');

            return;
        }

        try {
            $this->clear(new Bot($token), $message->channel_id, $through, $message->message_id);
        } catch (BotRefused $refused) {
            $this->refused($message, $refused->getMessage());

            return;
        } catch (ConnectionFailed $failed) {
            $this->record($message, ['clearing_failure' => $failed->getMessage()]);

            throw $failed;
        }

        $this->record($message, [
            'cleared_through' => $through->toDateTimeString(),
            'clearing_failure' => null,
            'clearing_failed_at' => null,
        ]);
    }

    /**
     * Turned down for good: the sweep waits before trying the channel again.
     */
    private function refused(RosterMessage $message, string $failure): void
    {
        $this->record($message, ['clearing_failure' => $failure, 'clearing_failed_at' => now()->toDateTimeString()]);
    }

    /**
     * Saves only while the Event still posts in the channel this job cleared, and that channel
     * is still watched.
     *
     * @param  array<string, ?string>  $values
     */
    private function record(RosterMessage $message, array $values): void
    {
        RosterMessage::query()
            ->whereKey($message->id)
            ->where('channel_id', $message->channel_id)
            ->whereNotNull('webhook')
            ->whereNotNull('cleared_through')
            ->update($values);
    }

    /**
     * Pages back through the channel from the moment the Occurrence ended, deleting as it goes,
     * until Discord has nothing older to list.
     *
     * @throws ConnectionFailed
     * @throws BotRefused
     */
    private function clear(Bot $bot, string $channelId, CarbonImmutable $through, ?string $rosterMessageId): void
    {
        $before = Bot::idAt($through);

        while (true) {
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
        }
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
