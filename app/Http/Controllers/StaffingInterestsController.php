<?php

namespace App\Http\Controllers;

use App\Models\EventOccurrence;
use App\Services\Staffing\StaffingInterests;
use App\Services\ZuluTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class StaffingInterestsController extends Controller
{
    public function update(Request $request, EventOccurrence $occurrence, StaffingInterests $interests): RedirectResponse
    {
        $validated = $request->validate([
            'positions' => ['required', 'array', 'min:1'],
            'positions.*' => ['integer'],
            'availabilities' => ['nullable', 'array', 'max:6'],
            'availabilities.*.from' => ['required', 'regex:'.ZuluTime::Pattern],
            'availabilities.*.until' => ['required', 'regex:'.ZuluTime::Pattern],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'positions.required' => 'Pick at least one position.',
            'availabilities.max' => 'Split your availability into at most 6 parts.',
            'availabilities.*.from.required' => 'Enter a start time.',
            'availabilities.*.until.required' => 'Enter an end time.',
            'availabilities.*.from.regex' => 'Use HH:MM.',
            'availabilities.*.until.regex' => 'Use HH:MM.',
        ]);

        $interests->submit(
            $request->user(),
            $occurrence,
            array_map('intval', $validated['positions']),
            array_values(array_map(fn (array $availability) => ['from' => $availability['from'], 'until' => $availability['until']], $validated['availabilities'] ?? [])),
            $validated['notes'] ?? null,
        );

        return Inertia::flash('success', 'Your interest has been saved.')->back();
    }

    public function destroy(Request $request, EventOccurrence $occurrence, StaffingInterests $interests): RedirectResponse
    {
        $interests->withdraw($request->user(), $occurrence);

        return Inertia::flash('success', 'Your interest has been withdrawn.')->back();
    }
}
