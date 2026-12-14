<?php

namespace App\Services\Integrations\Discord;

use App\Jobs\Discord\ClearRosterChannel;
use App\Models\Discord\RosterMessage;
use App\Models\Event;
use App\Services\Integrations\Feature;
use App\Services\Integrations\Integrations;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;

/**
 * Clears each Event's Roster channel once one of its Occurrences that wasn't cancelled has
 * ended: everything but pinned messages and the Roster message goes, through the bot. Only works
 * while Roster messages are on, as that's what knows each Event's channel.
 *
 * A channel is only cleared for Occurrences that end after it's first watched, so setting a
 * webhook or switching this on never clears what was said before. A channel that's turned
 * down for good, such as for a missing permission, waits an hour before it's tried again.
 */
class ClearRosterChannels extends Feature
{
    /** How long a channel waits after Clearing was turned down for good. */
    public const int RetryRefusedAfterMinutes = 60;

    public function key(): string
    {
        return 'clearing';
    }

    public function name(): string
    {
        return 'Clear Roster channels';
    }

    public function description(): string
    {
        return 'Once an event’s date has ended, deletes every message in its roster channel except pinned ones and the roster message, using the bot. Needs Roster messages on.';
    }

    /**
     * The sweep: it isn't a sync, so it doesn't record runs every five minutes.
     */
    public function scheduled(Schedule $schedule): void
    {
        $schedule->call(fn () => $this->sweep())
            ->name('integrations:discord.clearing')
            ->everyFiveMinutes()
            ->when(fn () => $this->isOn());
    }

    /**
     * Queue Clearing for every channel whose Event has a date that ended since it was last
     * cleared, and start watching channels it hasn't seen yet.
     */
    public function sweep(): void
    {
        $messages = RosterMessage::query()
            ->whereNotNull('webhook')
            ->whereNotNull('channel_id')
            ->with('event')
            ->get();

        foreach ($messages as $message) {
            if ($message->cleared_through === null) {
                $message->update(['cleared_through' => now()]);

                continue;
            }

            if ($message->event === null) {
                continue;
            }

            if ($message->clearing_failed_at?->isAfter(now()->subMinutes(self::RetryRefusedAfterMinutes))) {
                continue;
            }

            if ($this->dueThrough($message, $message->event) === null) {
                continue;
            }

            ClearRosterChannel::dispatch($message->event_id);
        }
    }

    /**
     * The end of the Event's latest Occurrence that wasn't cancelled and has ended since the
     * channel was last cleared, or null when there is none.
     */
    public function dueThrough(RosterMessage $message, Event $event): ?CarbonImmutable
    {
        if ($message->cleared_through === null) {
            return null;
        }

        if ($event->isDraft()) {
            return null;
        }

        $endsAt = $event->occurrences()
            ->notCancelled()
            ->where('ends_at', '<=', now())
            ->where('ends_at', '>', $message->cleared_through)
            ->max('ends_at');

        return $endsAt === null ? null : CarbonImmutable::parse($endsAt);
    }

    /**
     * Another Event whose webhook posts in the same channel. Such a channel is never cleared,
     * as Clearing for one Event would delete the other's coordination and Roster message.
     */
    public function sharingEvent(RosterMessage $message): ?RosterMessage
    {
        if ($message->channel_id === null) {
            return null;
        }

        return RosterMessage::query()
            ->where('channel_id', $message->channel_id)
            ->where('event_id', '!=', $message->event_id)
            ->whereNotNull('webhook')
            ->with('event')
            ->first();
    }

    /**
     * Channels are watched afresh once it's switched on again, so nothing said meanwhile is
     * cleared for a date that ended while it was off.
     */
    public function switchedOff(): void
    {
        RosterMessage::query()->update(['cleared_through' => null, 'clearing_failure' => null, 'clearing_failed_at' => null]);
    }

    public function needsAttention(): array
    {
        return RosterMessage::query()
            ->whereNotNull('clearing_failure')
            ->with('event')
            ->get()
            ->map(fn (RosterMessage $message) => ($message->event->name ?? "Deleted event {$message->event_id}").": roster channel not cleared. {$message->clearing_failure}")
            ->all();
    }

    /**
     * Switched on, and so are Roster messages.
     */
    public function isOn(): bool
    {
        $discord = app(Discord::class);
        $integrations = app(Integrations::class);

        if (! $integrations->isOn($discord, $this)) {
            return false;
        }

        $rosterMessages = $discord->feature('roster');

        return $rosterMessages !== null && $integrations->isOn($discord, $rosterMessages);
    }
}
