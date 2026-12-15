<?php

namespace App\Jobs\Concerns;

use App\Services\Integrations\Discord\Discord;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * A job that brings one Event's Discord Messages in line with the Event as it is when it runs.
 * Changes made while one is waiting are picked up by it, so a burst of them is one edit; jobs
 * for the same Event never run at once, so an older edit can't land after a newer one.
 */
trait CoalescedPerEvent
{
    /** How long to wait for more changes before editing. */
    public const int CoalesceSeconds = 5;

    public int $tries = 5;

    /** Discord is down or rate-limiting: wait longer each time. */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(public int $eventId) {}

    /**
     * Queue it once the change that caused it is committed. Discord being down never fails
     * that change, even where the queue runs jobs straight away: the queue or the sweep tries
     * again.
     */
    public static function soon(int $eventId): void
    {
        DB::afterCommit(function () use ($eventId) {
            try {
                static::dispatch($eventId)->delay(self::CoalesceSeconds);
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
     * The lock is named after the job's class as well, so different jobs for one Event don't wait on each other.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping((string) $this->eventId))->releaseAfter(10)->expireAfter(120)];
    }
}
