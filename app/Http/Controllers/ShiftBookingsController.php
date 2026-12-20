<?php

namespace App\Http\Controllers;

use App\Models\Shift;
use App\Services\Staffing\Staffing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class ShiftBookingsController extends Controller
{
    public function store(Request $request, Shift $shift, Staffing $staffing): RedirectResponse
    {
        $staffing->book($request->user(), $shift);

        return Inertia::flash('success', "You're booked on {$shift->position->callsign}.")->back();
    }

    public function destroy(Shift $shift, Staffing $staffing): RedirectResponse
    {
        Gate::authorize('deleteBooking', $shift);

        $staffing->unbook($shift);

        return Inertia::flash('success', 'The booking was cancelled.')->back();
    }
}
