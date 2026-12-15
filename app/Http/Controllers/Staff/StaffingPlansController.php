<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\Staffing\Staffing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Saves the staffing plan for one date of an event, from Users who can manage its staffing.
 */
class StaffingPlansController extends Controller
{
    /**
     * Save the positions plus their shifts or the roster, as planned on the staffing page.
     */
    public function update(Request $request, Event $event, Staffing $staffing): RedirectResponse
    {
        Gate::authorize('manageStaffing', $event);

        $validated = $request->validate([
            'occurrence_id' => ['required', 'integer'],
            'positions' => ['present', 'array'],
            'positions.*.kind' => ['sometimes', Rule::in(['position', 'section'])],
            'positions.*.key' => ['exclude_if:positions.*.kind,section', 'required', 'integer', 'distinct'],
            'positions.*.callsign' => ['exclude_if:positions.*.kind,section', 'required', 'string', 'max:20'],
            'positions.*.frequency' => ['exclude_if:positions.*.kind,section', 'nullable', 'string', 'max:10'],
            'positions.*.id' => ['exclude_unless:positions.*.kind,section', 'nullable', 'integer'],
            'positions.*.label' => ['exclude_unless:positions.*.kind,section', 'required', 'string', 'max:40'],
            'shifts' => ['sometimes', 'array'],
            'shifts.*.id' => ['nullable', 'integer'],
            'shifts.*.position' => ['required', 'integer'],
            'shifts.*.start' => ['required', 'integer'],
            'shifts.*.end' => ['required', 'integer'],
            'roster' => ['sometimes', 'array'],
            'roster.*.id' => ['nullable', 'integer'],
            'roster.*.position' => ['required', 'integer'],
            'roster.*.user_id' => ['required', 'integer'],
            'roster.*.start' => ['required', 'integer'],
            'roster.*.end' => ['required', 'integer'],
            'publish' => ['sometimes', 'boolean'],
        ], [
            'positions.*.label.required' => 'One or more sections haven’t been named.',
            'positions.*.label.max' => 'Keep section names to 40 characters.',
        ]);

        $occurrence = $event->occurrences()->findOrFail($validated['occurrence_id']);
        $staffing->savePlan($event, $occurrence, $validated);

        return Inertia::flash('success', ($validated['publish'] ?? false) ? 'Saved and published.' : 'Changes saved.')->back();
    }
}
