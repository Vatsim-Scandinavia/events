<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Event Staff cancelling a whole event, and putting it back on.
 */
class EventCancellationsController extends Controller
{
    public function store(Event $event): RedirectResponse
    {
        Gate::authorize('cancel', $event);

        $event->cancel();

        return Inertia::flash('success', "{$event->name} is cancelled.")->back();
    }

    public function destroy(Event $event): RedirectResponse
    {
        Gate::authorize('cancel', $event);

        $event->restore();

        return Inertia::flash('success', "{$event->name} is back on.")->back();
    }
}
