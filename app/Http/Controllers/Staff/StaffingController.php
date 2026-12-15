<?php

namespace App\Http\Controllers\Staff;

use App\Enums\StaffingMode;
use App\Http\Controllers\Controller;
use App\Http\Resources\EventsResource;
use App\Models\CatalogueAtcPosition;
use App\Models\Event;
use App\Models\EventOccurrence;
use App\Services\Staffing\Staffing;
use App\Services\Staffing\StaffingPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The page where Users who can manage staffing set up and plan an event's staffing.
 */
class StaffingController extends Controller
{
    public function edit(Request $request, Event $event, StaffingPresenter $staffing): Response
    {
        Gate::authorize('manageStaffing', $event);
        $occurrence = $this->occurrenceFor($request, $event);

        return Inertia::render('Events/Staffing', [
            'event' => (new EventsResource($event))->resolve(),
            ...$staffing->forStaff($event, $occurrence, $request->user()),
            // Known positions to suggest when adding one; empty unless an Integration fills it.
            'catalogue' => CatalogueAtcPosition::query()->orderBy('callsign')->get(['callsign', 'name', 'frequency']),
        ]);
    }

    /**
     * Changing the staffing mode clears the old mode's shifts, bookings, interest and roster.
     */
    public function update(Request $request, Event $event, Staffing $staffing): RedirectResponse
    {
        Gate::authorize('manageStaffing', $event);

        $validated = $request->validate([
            'mode' => ['required', Rule::enum(StaffingMode::class)],
            'interest_opens_hours' => ['required', 'integer', 'min:1', 'max:2160'],
            'interest_closes_hours' => ['required', 'integer', 'min:0', 'lt:interest_opens_hours'],
        ], [
            'interest_closes_hours.lt' => 'Interest must close after it opens.',
        ]);

        $staffing->configure(
            $event,
            StaffingMode::from($validated['mode']),
            $validated['interest_opens_hours'],
            $validated['interest_closes_hours'],
        );

        return Inertia::flash('success', 'Staffing settings saved.')->back();
    }

    /**
     * The occurrence picked with ?occurrence=, or the event's current one.
     */
    private function occurrenceFor(Request $request, Event $event): EventOccurrence
    {
        if ($request->filled('occurrence')) {
            return $event->occurrences()->whereKey($request->integer('occurrence'))->firstOrFail();
        }

        return $event->occurrenceToShow() ?? abort(404);
    }
}
