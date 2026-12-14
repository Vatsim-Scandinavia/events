<?php

namespace App\Http\Controllers;

use App\Models\EventOccurrence;
use App\Models\PositionShift;
use App\Models\ShiftBooking;
use App\Services\Staffing\ShiftBookings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class ShiftBookingsController extends Controller
{
    public function store(Request $request, EventOccurrence $occurrence, PositionShift $shift, ShiftBookings $bookings): RedirectResponse
    {
        $bookings->book($request->user(), $shift, $occurrence);

        return Inertia::flash('success', "You're booked on {$shift->position->callsign}.")->back();
    }

    public function destroy(ShiftBooking $booking, ShiftBookings $bookings): RedirectResponse
    {
        Gate::authorize('delete', $booking);

        $bookings->cancel($booking);

        return Inertia::flash('success', 'The booking was cancelled.')->back();
    }
}
