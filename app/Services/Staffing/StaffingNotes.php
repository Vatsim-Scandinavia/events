<?php

namespace App\Services\Staffing;

use App\Models\EventOccurrence;
use App\Models\EventPosition;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Something other than the core that has a word to say about staffing, shown next to it but
 * never enforced: an Integration feature warning that a controller isn't endorsed for a
 * position, or that a booking couldn't be sent on.
 */
interface StaffingNotes
{
    /**
     * Notes for Users who can view or manage staffing on the date's Shift Bookings and Roster
     * Entries, keyed "shift_booking:{id}" or "roster_entry:{id}". The controller concerned sees
     * them too.
     *
     * @return array<string, list<string>>
     */
    public function staffingNotes(EventOccurrence $occurrence): array;

    /**
     * What the controller should know before working each of one event's positions, such as a
     * missing endorsement, keyed by position id. Positions with nothing to say, or that it can't
     * tell about, are left out. Asked once for them all, so it needn't query for each.
     *
     * @param  Collection<int, EventPosition>  $positions
     * @return array<int, string>
     */
    public function positionNotes(User $controller, Collection $positions): array;
}
