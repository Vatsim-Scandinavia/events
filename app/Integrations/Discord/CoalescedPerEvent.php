<?php

namespace App\Integrations\Discord;

use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * A job that brings one Event's Hub messages in line with the Event as it is when it runs.
 * Changes made while one is waiting are picked up by it, so a burst of them is one edit; jobs
 * for the same Event never run at once, so an older edit can't land after a newer one.
 */
trait CoalescedPerEvent
{
    /** How long to wait for more changes before editing. */
    public const int COALESCE_SECONDS = 5;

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
        return [(new WithoutOverlapping("{$this->lockPrefix()}-{$this->eventId}"))->releaseAfter(10)->expireAfter(120)];
    }

    /**
     * What the lock on one Event's job is named after, so different jobs for it don't wait on each other.
     */
    abstract protected function lockPrefix(): string;
}
