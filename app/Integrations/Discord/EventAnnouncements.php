<?php

namespace App\Integrations\Discord;

use App\Events\EventPublished;
use App\Integrations\Feature;
use App\Integrations\Integrations;
use App\Models\EventOccurrence;
use App\Staffing\StaffingChanged;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event as Events;

/**
 * Announces each Event in the Events channel when it's published, and keeps the Announcement
 * showing its next date that isn't cancelled (UpdateAnnouncement) until it's Withdrawn. A sweep
 * every few minutes moves Announcements on once their date ends, Withdraws stale ones and
 * catches anything missed. Discord being down never stops staff.
 *
 * Switched off, it Withdraws every Announcement and forgets them.
 */
class EventAnnouncements extends Feature
{
    public const int DEFAULT_STALE_LIMIT_DAYS = 14;

    public function key(): string
    {
        return 'announcements';
    }

    public function name(): string
    {
        return 'Event announcements';
    }

    public function description(): string
    {
        return 'Announces each event in the events channel when it’s published, keeps the announcement up to date and deletes it once nothing is left to come or it has been up for the stale limit.';
    }

    public function boot(): void
    {
        Events::listen(EventPublished::class, function (EventPublished $published) {
            if (! $this->isOn()) {
                return;
            }

            Announcement::query()->firstOrCreate(['event_id' => $published->event->id]);
            UpdateAnnouncement::soon($published->event->id);
        });

        Events::listen(StaffingChanged::class, function (StaffingChanged $changed) {
            if (! $this->isOn()) {
                return;
            }

            $eventIds = EventOccurrence::query()->whereKey($changed->occurrenceIds)->distinct()->pluck('event_id')
                // A deleted Event's dates are gone, but its Announcement is still there to Withdraw.
                ->merge(Announcement::query()->whereDoesntHave('event')->pluck('event_id'));

            foreach (Announcement::query()->whereIn('event_id', $eventIds)->whereNull('withdrawn_at')->pluck('event_id') as $eventId) {
                UpdateAnnouncement::soon($eventId);
            }
        });
    }

    /**
     * The sweep: it isn't a sync, so it doesn't record runs every five minutes.
     */
    public function scheduled(Schedule $schedule): void
    {
        $schedule->call(fn () => $this->sweep())
            ->name('integrations:discord.announcements')
            ->everyFiveMinutes()
            ->when(fn () => $this->isOn());
    }

    /**
     * Queue every Announcement not yet Withdrawn to be brought in line. Nothing is sent from
     * here, and one that hasn't changed isn't edited.
     */
    public function sweep(): void
    {
        foreach (Announcement::query()->whereNull('withdrawn_at')->pluck('event_id') as $eventId) {
            UpdateAnnouncement::soon($eventId);
        }
    }

    /**
     * How many days an Announcement stays up before it's Withdrawn as stale.
     */
    public function staleLimitDays(): int
    {
        $days = (int) app(Integrations::class)->configuration(app(Discord::class))->get('announcement_stale_days');

        return $days > 0 ? $days : self::DEFAULT_STALE_LIMIT_DAYS;
    }

    /**
     * Announcements that would no longer be kept up to date are Withdrawn, and forgotten.
     */
    public function switchedOff(): void
    {
        foreach (Announcement::query()->whereNotNull('message_id')->get() as $announcement) {
            WithdrawMessage::dispatch((string) $announcement->posted_webhook, (string) $announcement->message_id)->afterCommit();
        }

        Announcement::query()->delete();
    }

    public function needsAttention(): array
    {
        return Announcement::query()
            ->whereNotNull('failure')
            ->with('event')
            ->get()
            ->map(fn (Announcement $announcement) => ($announcement->event->name ?? "Deleted event {$announcement->event_id}").": announcement not updated. {$announcement->failure}")
            ->all();
    }

    public function isOn(): bool
    {
        return app(Integrations::class)->isOn(app(Discord::class), $this);
    }
}
