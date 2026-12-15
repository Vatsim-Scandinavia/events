<?php

namespace App\Jobs\Discord;

use App\Exceptions\ConnectionFailed;
use App\Jobs\Concerns\CoalescedPerEvent;
use App\Models\Discord\Reminder;
use App\Models\Event;
use App\Models\EventOccurrence;
use App\Services\Integrations\Discord\Discord;
use App\Services\Integrations\Discord\EventReminders;
use App\Services\Integrations\Discord\EventsChannelContent;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;

/**
 * Brings one Event's Reminders in line with its dates as they are when the job runs: posts one
 * for each date that isn't cancelled from the lead time before it starts, edits them when what
 * they show changes, and removes each once its date ends, is cancelled or moves away. One
 * Discord won't take is tried again until its date starts, then given up. Jobs for the same
 * Event never run at once.
 */
class UpdateReminders implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use CoalescedPerEvent;
    use Queueable;

    /** How long a Reminder that gave up stays on the Integrations page after its date ends. */
    public const int GaveUpShownHours = 24;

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
        if ($event === null || $event->isDraft()) {
            return collect();
        }

        return $event->occurrences()
            ->upcoming()
            ->where('starts_at', '<=', now()->addMinutes($leadMinutes))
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

        $reminder->show(EventsChannelContent::reminder($event, $occurrence, $roleId));
    }

    /**
     * Whether a Reminder that never made it still tells Administrators so: until a day after its
     * date.
     */
    private function showsGivingUp(Reminder $reminder, ?EventOccurrence $occurrence): bool
    {
        return $reminder->failure !== null
            && $occurrence !== null
            && $occurrence->hasStarted()
            && $occurrence->ends_at->addHours(self::GaveUpShownHours)->isFuture();
    }
}
