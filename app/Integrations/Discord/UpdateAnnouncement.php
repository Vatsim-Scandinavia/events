<?php

namespace App\Integrations\Discord;

use App\Integrations\ConnectionFailed;
use App\Models\Event;
use App\Models\EventOccurrence;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Brings one Event's Announcement in line with the Event as it is when the job runs: posts it,
 * edits it to show the next date that isn't cancelled, or Withdraws it once there's none, the
 * Event is gone, or it has been up for the stale limit. Jobs for the same Event never run at
 * once, so an older edit can't land after a newer one.
 */
class UpdateAnnouncement implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** How long to wait for more changes before editing. */
    public const int COALESCE_SECONDS = 5;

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
        return [(new WithoutOverlapping("announcement-{$this->eventId}"))->releaseAfter(10)->expireAfter(120)];
    }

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

        try {
            if ($event === null) {
                $announcement->withdraw();
                $announcement->delete();

                return;
            }

            $next = $this->nextDate($event);
            $isStale = $announcement->announced_at !== null && $announcement->announced_at->addDays($feature->staleLimitDays())->lessThanOrEqualTo(now());

            if ($next === null || $isStale) {
                $announcement->withdraw();

                return;
            }

            if ($announcement->show(EventsChannelContent::announcement($event, $next))) {
                $announcement->announced_at ??= now();
                $announcement->save();
            }
        } catch (WebhookRefused $refused) {
            $announcement->update(['failure' => $refused->getMessage()]);
        } catch (ConnectionFailed $failed) {
            $announcement->update(['failure' => $failed->getMessage()]);

            throw $failed;
        }
    }

    /**
     * The date it shows: the next one that hasn't ended and isn't cancelled. None for a Draft
     * or a cancelled Event.
     */
    private function nextDate(Event $event): ?EventOccurrence
    {
        if ($event->isDraft() || $event->isCancelled()) {
            return null;
        }

        return $event->occurrences()
            ->whereNull('cancelled_at')
            ->where('ends_at', '>', now())
            ->first();
    }
}
