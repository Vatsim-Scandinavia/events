<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\Staffing\Staffing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Publishes a Draft for Users who can manage it, so everyone can see it. There's no unpublishing.
 */
class EventPublicationsController extends Controller
{
    public function store(Event $event, Staffing $staffing): RedirectResponse
    {
        Gate::authorize('publish', $event);

        $staffing->publish($event);

        Inertia::flash('success', "{$event->name} is published.");

        return redirect()->route('events.show', $event);
    }
}
