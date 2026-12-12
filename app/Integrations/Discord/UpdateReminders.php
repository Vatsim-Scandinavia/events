<?php

namespace App\Integrations\Discord;

use App\Integrations\ConnectionFailed;
use App\Models\Event;
use App\Models\EventOccurrence;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Brings one Event's Reminders in line with its dates as they are when the job runs: posts one
 * for each date that isn't cancelled from the lead time before it starts, edits them when what
 * they show changes, and Withdraws each once its date ends, is cancelled or moves away. One
 * Discord won't take is tried again until its date starts, then given up. Jobs for the same
 * Event never run at once.
 */
class UpdateReminders implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** How long to wait for more changes before editing. */
    public const int COALESCE_SECONDS = 5;

    /** How long a Reminder that gave up stays on the Integrations page after its date ends. */
    public const int GAVE_UP_SHOWN_HOURS = 24;

    public int $tries = 5;

    /** Discord is down or rate-limiting: wait longer each time. */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(public int $eventId) {}

    /**
     * Queue it once the change that caused it is committed. Discord being down never fails
     * that change: the queue or the sweep tries again.
     */
    public static function soon(int $eventId): void
    {
        DB::afterCommit(function () use ($eventId) {
            try {
                static::dispatch($eventId)->delay(self::COALESCE_SECONDS);
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }

    public function uniqueId(): string
    {
        return (string) $this->eventId;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("reminders-{$this->eventId}"))->releaseAfter(10)->expireAfter(120)];
    }

    /**
     * @throws ConnectionFailed to try again later
     */
    public function handle(): void
    {
        $feature = app(Discord::class)->feature('reminders');

        if (! $feature instanceof EventReminders || ! $feature->isOn()) {
            return;
        }

        $event = Event::query()->find($this->eventId);
        $reminders = Reminder::query()->where('event_id', $this->eventId)->get()->keyBy('event_occurrence_id');
        $due = $this->due($event, $feature->leadMinutes());
        $occurrences = EventOccurrence::query()->whereKey($reminders->keys())->get()->keyBy('id')->union($due);
        $failed = null;

        foreach ($reminders->keys()->merge($due->keys())->unique() as $occurrenceId) {
            try {
                $this->bringInLine($event, $occurrences->get($occurrenceId), $reminders->get($occurrenceId), $due->has($occurrenceId), $feature->notificationRoleId(), $occurrenceId);
            } catch (ConnectionFailed $connectionFailed) {
                $failed = $connectionFailed;
            }
        }

        if ($failed !== null) {
            throw $failed;
        }
    }

    /**
     * The dates that should have a Reminder up now: not cancelled, from the lead time before
     * they start until they end.
     *
     * @return Collection<int, EventOccurrence>
     */
    private function due(?Event $event, int $leadMinutes): Collection
    {
        if ($event === null || $event->isDraft() || $event->isCancelled()) {
            return collect();
        }

        return $event->occurrences()
            ->whereNull('cancelled_at')
            ->where('starts_at', '<=', now()->addMinutes($leadMinutes))
            ->where('ends_at', '>', now())
            ->get()
            ->keyBy('id');
    }

    /**
     * @throws ConnectionFailed
     */
    private function bringInLine(?Event $event, ?EventOccurrence $occurrence, ?Reminder $reminder, bool $isDue, ?string $roleId, int $occurrenceId): void
    {
        if ($reminder?->withdrawn_at !== null) {
            if ($occurrence === null || $occurrence->hasEnded()) {
                $reminder->delete();
            }

            return;
        }

        if ($reminder?->message_id !== null && ! $isDue) {
            $reminder->withdraw();
            $reminder->delete();

            return;
        }

        // Too late for a Reminder that never made it: it gave up once its date started.
        if ($reminder?->message_id === null && ($occurrence === null || ! $isDue || $occurrence->hasStarted())) {
            if ($reminder !== null && ! $this->showsGivingUp($reminder, $occurrence)) {
                $reminder->delete();
            }

            return;
        }

        /** @var Event $event */
        $reminder ??= new Reminder(['event_id' => $this->eventId, 'event_occurrence_id' => $occurrenceId]);

        try {
            $reminder->show(EventsChannelContent::reminder($event, $occurrence, $roleId));
        } catch (WebhookRefused $refused) {
            $reminder->fill(['failure' => $refused->getMessage()])->save();
        } catch (ConnectionFailed $failed) {
            $reminder->fill(['failure' => $failed->getMessage()])->save();

            throw $failed;
        }
    }

    /**
     * Whether a Reminder that never made it still tells admins so: until a day after its date.
     */
    private function showsGivingUp(Reminder $reminder, ?EventOccurrence $occurrence): bool
    {
        return $reminder->failure !== null
            && $occurrence !== null
            && $occurrence->hasStarted()
            && $occurrence->ends_at->addHours(self::GAVE_UP_SHOWN_HOURS)->isFuture();
    }
}
