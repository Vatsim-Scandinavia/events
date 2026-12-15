<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\Staffing\Staffing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Cancels a whole event for Users who can manage it, and restores it.
 */
class EventCancellationsController extends Controller
{
    public function store(Event $event, Staffing $staffing): RedirectResponse
    {
        Gate::authorize('cancel', $event);

        $staffing->cancel($event);

        return Inertia::flash('success', "{$event->name} is cancelled.")->back();
    }

    public function destroy(Event $event, Staffing $staffing): RedirectResponse
    {
        Gate::authorize('cancel', $event);

        $staffing->restore($event);

        return Inertia::flash('success', "{$event->name} is back on.")->back();
    }
}
