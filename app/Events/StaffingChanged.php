<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Something about who works which position when changed on these dates: a booking, the
 * positions or shifts, a roster, the dates themselves, or whether they're cancelled. Fired
 * once the change is committed, for Integrations to follow; the core itself
 * never listens. Only App\Services\Staffing\Staffing dispatches it, once per Staffing change.
 */
class StaffingChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  list<int>  $occurrenceIds  Including dates that were deleted.
     */
    public function __construct(public array $occurrenceIds) {}
}
