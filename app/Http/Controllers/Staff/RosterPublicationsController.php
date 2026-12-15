<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\EventOccurrence;
use App\Services\Staffing\Staffing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Publishing and hiding a roster. Its slots are saved with the staffing plan.
 */
class RosterPublicationsController extends Controller
{
    public function store(EventOccurrence $occurrence, Staffing $staffing): RedirectResponse
    {
        Gate::authorize('manageStaffing', $occurrence->event);

        $staffing->publishRoster($occurrence);

        return Inertia::flash('success', 'The roster is published.')->back();
    }

    public function destroy(EventOccurrence $occurrence, Staffing $staffing): RedirectResponse
    {
        Gate::authorize('manageStaffing', $occurrence->event);

        $staffing->unpublishRoster($occurrence);

        return Inertia::flash('success', 'The roster is hidden again.')->back();
    }
}
