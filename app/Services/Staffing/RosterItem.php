<?php

namespace App\Services\Staffing;

use App\Models\EventPosition;
use App\Models\EventSection;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * One line of a Roster: a Shift, with the position it's on and the Section that falls under.
 */
class RosterItem
{
    /**
     * @param  ?EventSection  $section  The Section the position falls under.
     */
    public function __construct(
        public Shift $shift,
        public EventPosition $position,
        public ?EventSection $section,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
    ) {}

    /**
     * Whether it comes from a Shift Template, as Shifts under Open Booking do.
     */
    public function hasTemplate(): bool
    {
        return $this->shift->hasTemplate();
    }

    /**
     * Who works it, or null while it's open.
     */
    public function controller(): ?User
    {
        return $this->shift->user;
    }
}
