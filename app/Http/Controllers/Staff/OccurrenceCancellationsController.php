<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\EventOccurrence;
use App\Services\DisplayTime;
use App\Services\Staffing\Staffing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Cancels one date of an event for Users who can manage it, and restores it.
 */
class OccurrenceCancellationsController extends Controller
{
    public function store(EventOccurrence $occurrence, DisplayTime $display, Staffing $staffing): RedirectResponse
    {
        Gate::authorize('cancel', $occurrence->event);

        $staffing->cancel($occurrence);

        return Inertia::flash('success', "{$display->date($occurrence->starts_at)} is cancelled.")->back();
    }

    public function destroy(EventOccurrence $occurrence, DisplayTime $display, Staffing $staffing): RedirectResponse
    {
        Gate::authorize('cancel', $occurrence->event);

        $staffing->restore($occurrence);

        return Inertia::flash('success', "{$display->date($occurrence->starts_at)} is back on.")->back();
    }
}
