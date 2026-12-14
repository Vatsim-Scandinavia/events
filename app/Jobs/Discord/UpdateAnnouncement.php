<?php

namespace App\Jobs\Discord;

use App\Exceptions\ConnectionFailed;
use App\Jobs\Concerns\CoalescedPerEvent;
use App\Models\Discord\Announcement;
use App\Models\Event;
use App\Services\Integrations\Discord\Discord;
use App\Services\Integrations\Discord\EventAnnouncements;
use App\Services\Integrations\Discord\EventsChannelContent;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Brings one Event's Announcement in line with the Event as it is when the job runs: posts it,
 * edits it to show the next date that isn't cancelled, or Withdraws it once there's none, the
 * Event is gone, or it has been up for the stale limit. Jobs for the same Event never run at
 * once, so an older edit can't land after a newer one.
 */
class UpdateAnnouncement implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use CoalescedPerEvent;
    use Queueable;

    /**
     * @throws ConnectionFailed to try again later
     */
    public function handle(): void
    {
        $feature = app(Discord::class)->feature('announcements');
        $announcement = Announcement::query()->where('event_id', $this->eventId)->first();

        if (! $feature instanceof EventAnnouncements || ! $feature->isOn() || $announcement === null || $announcement->withdrawn_at !== null) {
            return;
        }

        $event = Event::query()->find($this->eventId);

        if ($event === null) {
            $announcement->withdraw();
            $announcement->delete();

            return;
        }

        $next = $event->isDraft() ? null : $event->nextOccurrence();
        $isStale = $announcement->announced_at !== null && $announcement->announced_at->addDays($feature->staleLimitDays())->lessThanOrEqualTo(now());

        if ($next === null || $isStale) {
            $announcement->withdraw();

            return;
        }

        if ($announcement->show(EventsChannelContent::announcement($event, $next))) {
            $announcement->announced_at ??= now();
            $announcement->save();
        }
    }
}
