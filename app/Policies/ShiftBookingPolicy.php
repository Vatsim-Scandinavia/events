<?php

namespace App\Policies;

use App\Models\ShiftBooking;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who may cancel a shift booking, and until when.
 *
 * Administrators pass every check before these run (see AppServiceProvider). Whether a shift
 * may be booked at all lives in App\Staffing\ShiftBookings.
 */
class ShiftBookingPolicy
{
    /**
     * Controllers can drop their own booking until the event starts; someone who manages the
     * event's staffing can remove any booking until the event ends, after which bookings are
     * kept as the record of who controlled.
     */
    public function delete(User $user, ShiftBooking $shiftBooking): Response
    {
        $occurrence = $shiftBooking->occurrence;

        if ($user->can('manageStaffing', $occurrence->event)) {
            if ($occurrence->hasEnded()) {
                return Response::deny('Bookings are archived once the event has ended.');
            }

            return Response::allow();
        }

        if ($shiftBooking->user_id !== $user->id) {
            return Response::deny('You can no longer cancel this booking.');
        }

        if ($occurrence->hasStarted()) {
            return Response::deny('You can no longer cancel this booking.');
        }

        return Response::allow();
    }
}
