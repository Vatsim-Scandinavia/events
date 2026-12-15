<?php

namespace App\Services\Staffing;

use App\Enums\RepeatInterval;
use App\Models\Event;
use Carbon\CarbonImmutable;

/**
 * When an event takes place, as staff enter it: its first date's start and end, the time zone
 * its dates keep their local time in, and how it repeats. With neither a count nor a last
 * date, an event that repeats does so indefinitely.
 */
class ScheduleInput
{
    /**
     * @param  ?string  $until  The last date as YYYY-MM-DD, in the event's time zone.
     */
    public function __construct(
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public string $timezone = 'UTC',
        public RepeatInterval $repeats = RepeatInterval::None,
        public ?int $count = null,
        public ?string $until = null,
    ) {}

    /**
     * The schedule the event was last saved with.
     */
    public static function of(Event $event): self
    {
        return new self(
            $event->starts_at,
            $event->ends_at,
            $event->timezone,
            $event->repeats,
            $event->repeat_count,
            $event->repeat_until?->toDateString(),
        );
    }

    /**
     * As the event keeps it, with its first date in UTC.
     *
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        return [
            'starts_at' => $this->startsAt->utc(),
            'ends_at' => $this->endsAt->utc(),
            'timezone' => $this->timezone,
            'repeats' => $this->repeats,
            'repeat_count' => $this->count,
            'repeat_until' => $this->until,
        ];
    }
}
