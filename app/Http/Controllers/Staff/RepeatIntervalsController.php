<?php

namespace App\Http\Controllers\Staff;

use App\Enums\RepeatInterval;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The repeat intervals the event form offers for a first date. Which fit, and how they read,
 * is decided by RepeatInterval alone, so the picker can't offer one that saving would refuse.
 */
class RepeatIntervalsController extends Controller
{
    /**
     * The intervals that fit the first date, and the closest of them to the one picked now,
     * for the form to switch to when the date no longer suits it.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'first' => ['required', 'date_format:Y-m-d'],
            'repeats' => ['required', Rule::enum(RepeatInterval::class)],
        ]);
        $first = CarbonImmutable::parse($validated['first']);

        return response()->json([
            'options' => RepeatInterval::optionsFor($first),
            'repeats' => RepeatInterval::from($validated['repeats'])->closestFitting($first)->value,
        ]);
    }
}
