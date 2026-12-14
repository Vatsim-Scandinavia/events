<?php

namespace App\Jobs\Discord;

use App\Exceptions\ConnectionFailed;
use App\Jobs\Concerns\CoalescedPerEvent;
use App\Models\Discord\RosterMessage;
use App\Models\Event;
use App\Services\Integrations\Discord\Discord;
use App\Services\Integrations\Discord\RosterMessageContent;
use App\Services\Integrations\Discord\RosterMessages;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Brings one Event's Roster message in line with its staffing and webhook as they are when the
 * job runs: posts it, edits it, or deletes it once its webhook is replaced or removed or the
 * Event is gone. Changes made while one is waiting are picked up by it, so a burst of bookings
 * is one edit; jobs for the same Event never run at once, so an older edit can't land after a
 * newer one. It's the only thing that writes which message was posted (see RosterMessage).
 */
class UpdateRosterMessage implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use CoalescedPerEvent;
    use Queueable;

    /**
     * @throws ConnectionFailed to try again later
     */
    public function handle(): void
    {
        $feature = app(Discord::class)->feature('roster');
        $message = RosterMessage::query()->where('event_id', $this->eventId)->first();

        if (! $feature instanceof RosterMessages || ! $feature->isOn() || $message === null) {
            return;
        }

        $event = Event::query()->find($this->eventId);

        if ($event === null) {
            $message->withdraw();
            $message->delete();

            return;
        }

        if ($message->webhook === null) {
            $message->withdraw();
            // Unless a new webhook was set on the Event meanwhile.
            RosterMessage::query()->whereKey($message->id)->whereNull('webhook')->delete();

            return;
        }

        // Nothing is shown before the Event is public, and an Event is never unpublished.
        if ($event->isDraft()) {
            return;
        }

        $message->show(RosterMessageContent::for($event));
    }
}
