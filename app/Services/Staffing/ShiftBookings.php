<?php

namespace App\Services\Staffing;

use App\Models\Shift;
use App\Models\User;
use App\Services\DisplayTime;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Controllers booking Shifts under Open Booking, first come, first served.
 */
class ShiftBookings
{
    /**
     * Writes the booking without announcing it. Call it through Staffing::book, whose
     * transaction holds the lock on the controller until the booking is in.
     *
     * @throws AuthorizationException when the user isn't an eligible controller
     * @throws ValidationException when the Shift can't be booked
     */
    public function book(User $user, Shift $shift): Shift
    {
        StaffingEligibility::for($shift->occurrence, $user)->ensureCanBook();

        if (! $shift->hasTemplate()) {
            throw ValidationException::withMessages(['booking' => 'This shift is assigned by staff, so it can’t be booked.']);
        }

        // Serialise a controller's bookings so two simultaneous requests can't both pass the overlap check.
        User::query()->whereKey($user->id)->lockForUpdate()->first();

        $clash = $user->shifts()
            ->with('position')
            ->whereKeyNot($shift->id)
            ->whereHas('occurrence', fn ($query) => $query->where('ends_at', '>', now()))
            ->where('starts_at', '<', $shift->ends_at)
            ->where('ends_at', '>', $shift->starts_at)
            ->first();

        if ($clash) {
            throw ValidationException::withMessages([
                'booking' => "This shift overlaps your shift on {$clash->position->callsign} ("
                    .DisplayTime::for($user)->range($clash->starts_at, $clash->ends_at).').',
            ]);
        }

        // Only fills an open Shift, so whoever comes first keeps it.
        $booked = Shift::query()->whereKey($shift->id)->whereNull('user_id')->update(['user_id' => $user->id]);

        if ($booked === 0) {
            throw ValidationException::withMessages(['booking' => 'Someone else has already booked this shift.']);
        }

        return $shift->refresh();
    }
}
