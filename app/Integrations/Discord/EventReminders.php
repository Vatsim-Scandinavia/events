<?php

namespace App\Integrations\Discord;

use App\Integrations\Feature;
use App\Integrations\Integrations;
use App\Models\EventOccurrence;
use App\Services\DisplayTime;
use App\Staffing\StaffingChanged;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Event as Events;

/**
 * Posts a Reminder in the Events channel the lead time before each date that isn't cancelled,
 * pinging the Event notification role, and Withdraws it once the date ends (UpdateReminders).
 * A sweep every minute posts the ones that come due and Withdraws the ones that are over.
 *
 * Switched off, it Withdraws every Reminder and forgets them.
 */
class EventReminders extends Feature
{
    public const int DEFAULT_LEAD_MINUTES = 120;

    public function key(): string
    {
        return 'reminders';
    }

    public function name(): string
    {
        return 'Event reminders';
    }

    public function description(): string
    {
        return 'Posts a reminder in the events channel shortly before each date starts, pinging the event notification role, and deletes it once the date ends.';
    }

    public function boot(): void
    {
        Events::listen(StaffingChanged::class, function (StaffingChanged $changed) {
            if (! $this->isOn()) {
                return;
            }

            // Only dates with a Reminder, or about to get one: a booking a month ahead changes none.
            $eventIds = Reminder::query()->whereIn('event_occurrence_id', $changed->occurrenceIds)->pluck('event_id')
                ->merge(EventOccurrence::query()
                    ->whereKey($changed->occurrenceIds)
                    ->where('starts_at', '<=', now()->addMinutes($this->leadMinutes()))
                    ->where('ends_at', '>', now())
                    ->pluck('event_id'));

            foreach ($eventIds->unique() as $eventId) {
                UpdateReminders::soon($eventId);
            }
        });
    }

    /**
     * The sweep: it isn't a sync, so it doesn't record runs every minute.
     */
    public function scheduled(Schedule $schedule): void
    {
        $schedule->call(fn () => $this->sweep())
            ->name('integrations:discord.reminders')
            ->everyMinute()
            ->when(fn () => $this->isOn());
    }

    /**
     * Queue every Event with a Reminder, or a date that has come within the lead time without
     * one, to be brought in line. Nothing is sent from here.
     */
    public function sweep(): void
    {
        $comingDue = EventOccurrence::query()
            ->whereNull('cancelled_at')
            ->where('starts_at', '<=', now()->addMinutes($this->leadMinutes()))
            ->where('starts_at', '>', now())
            ->whereHas('event', fn (Builder $event) => $event->whereNotNull('published_at')->whereNull('cancelled_at'))
            ->whereNotIn('id', Reminder::query()->select('event_occurrence_id'))
            ->pluck('event_id');

        foreach (Reminder::query()->pluck('event_id')->merge($comingDue)->unique() as $eventId) {
            UpdateReminders::soon($eventId);
        }
    }

    /**
     * How long before a date starts its Reminder is posted.
     */
    public function leadMinutes(): int
    {
        $minutes = (int) app(Integrations::class)->configuration(app(Discord::class))->get('reminder_lead_minutes');

        return $minutes > 0 ? $minutes : self::DEFAULT_LEAD_MINUTES;
    }

    /**
     * The Event notification role, or null to post without a ping.
     */
    public function notificationRoleId(): ?string
    {
        $roleId = app(Integrations::class)->configuration(app(Discord::class))->get('event_notification_role');

        return filled($roleId) ? (string) $roleId : null;
    }

    /**
     * Reminders that would no longer be Withdrawn when their date ends are Withdrawn now, and
     * forgotten.
     */
    public function switchedOff(): void
    {
        foreach (Reminder::query()->whereNotNull('message_id')->get() as $reminder) {
            WithdrawMessage::dispatch((string) $reminder->posted_webhook, (string) $reminder->message_id)->afterCommit();
        }

        Reminder::query()->delete();
    }

    /**
     * Reminders that never made it before their date started, and posted ones Discord
     * wouldn't let be edited.
     */
    public function needsAttention(): array
    {
        $time = new DisplayTime;

        return Reminder::query()
            ->whereNotNull('failure')
            ->where(fn (Builder $query) => $query
                ->whereNotNull('message_id')
                ->orWhereHas('occurrence', fn (Builder $occurrence) => $occurrence->where('starts_at', '<=', now())))
            ->with(['event', 'occurrence'])
            ->get()
            ->map(function (Reminder $reminder) use ($time) {
                $name = $reminder->event->name ?? "Deleted event {$reminder->event_id}";
                $what = $reminder->message_id !== null ? 'not updated' : 'not posted';

                return "{$name}: reminder for {$time->moment($reminder->occurrence->starts_at)} {$what}. {$reminder->failure}";
            })
            ->all();
    }

    public function isOn(): bool
    {
        return app(Integrations::class)->isOn(app(Discord::class), $this);
    }
}
