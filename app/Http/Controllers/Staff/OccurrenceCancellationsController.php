<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\EventOccurrence;
use App\Services\DisplayTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Event Staff cancelling one date of an event, and putting it back on.
 */
class OccurrenceCancellationsController extends Controller
{
    public function store(EventOccurrence $occurrence, DisplayTime $display): RedirectResponse
    {
        Gate::authorize('cancel', $occurrence->event);

        $occurrence->cancel();

        return Inertia::flash('success', "{$display->date($occurrence->starts_at)} is cancelled.")->back();
    }

    public function destroy(EventOccurrence $occurrence, DisplayTime $display): RedirectResponse
    {
        Gate::authorize('cancel', $occurrence->event);

        $occurrence->restore();

        return Inertia::flash('success', "{$display->date($occurrence->starts_at)} is back on.")->back();
    }
}
