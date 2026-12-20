<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\EventRequest;
use App\Models\Event;
use App\Models\EventOccurrence;
use App\Models\EventType;
use App\Models\Fir;
use App\Services\DisplayTime;
use App\Services\EventAuthoring;
use App\Services\EventBanners;
use App\Services\Integrations\EventField;
use App\Services\Staffing\EventSchedule;
use App\Services\Staffing\Staffing;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The pages where Users who can manage events create, edit and delete them.
 */
class EventManagementController extends Controller
{
    public function create(EventAuthoring $authoring): Response
    {
        return Inertia::render('Events/Form', [
            'event' => null,
            'types' => $this->types(),
            'firs' => $this->firs(),
            'timezones' => DateTimeZone::listIdentifiers(),
            'maxDates' => EventSchedule::MaxDates,
            'integrationFields' => $authoring->integrationFields(null)->map(fn (EventField $field) => $field->toArray())->all(),
        ]);
    }

    public function store(EventRequest $request, EventAuthoring $authoring): RedirectResponse
    {
        $event = $authoring->save(null, $request->eventInput());

        Inertia::flash('success', 'Draft created. Publish it when it’s ready for everyone to see.');

        return redirect()->route('events.show', $event);
    }

    public function edit(Event $event, EventBanners $banners, EventAuthoring $authoring): Response
    {
        Gate::authorize('update', $event);

        $occurrences = $event->occurrences()->withCount([
            'shifts as bookings_count' => fn ($query) => $query->whereNotNull('shift_template_id')->whereNotNull('user_id'),
            'interests',
            'shifts as roster_count' => fn ($query) => $query->whereNull('shift_template_id'),
        ])->get();
        // Staff see and edit times in the zone they scheduled the event in.
        $display = new DisplayTime($event->timezone);

        return Inertia::render('Events/Form', [
            'event' => [
                'id' => $event->id,
                'key' => $event->getRouteKey(),
                'firId' => $event->fir_id,
                'name' => $event->name,
                'typeId' => $event->event_type_id,
                'description' => $event->description,
                'summary' => $event->summary,
                'airports' => $event->airports,
                'routes' => $event->routes ?? [],
                'bannerUrl' => $banners->url($event->banner_path),
                'bookingUrl' => $event->booking_url,
                'briefingUrl' => $event->briefing_url,
                'startsAt' => $display->local($event->starts_at)->format('Y-m-d H:i'),
                'endsAt' => $display->local($event->ends_at)->format('Y-m-d H:i'),
                'timezone' => $event->timezone,
                'repeats' => $event->repeats->value,
                'repeatCount' => $event->repeat_count,
                'repeatUntil' => $event->repeat_until?->toDateString(),
                'cancelled' => $event->isCancelled(),
                'dates' => $occurrences->map(fn (EventOccurrence $occurrence) => [
                    'id' => $occurrence->id,
                    'date' => $display->local($occurrence->starts_at)->toDateString(),
                    'time' => $display->range($occurrence->starts_at, $occurrence->ends_at),
                    'hasStarted' => $occurrence->hasStarted(),
                    'hasEnded' => $occurrence->hasEnded(),
                    // Cancelled on its own; the event's own cancellation is `cancelled` above.
                    'cancelled' => $occurrence->cancelled_at !== null,
                    'bookings' => $occurrence->bookings_count,
                    'interests' => $occurrence->interests_count,
                    'roster' => $occurrence->roster_count,
                ])->values(),
            ],
            'types' => $this->types(),
            'firs' => $this->firs($event),
            'timezones' => DateTimeZone::listIdentifiers(),
            'maxDates' => EventSchedule::MaxDates,
            'integrationFields' => $authoring->integrationFields($event)->map(fn (EventField $field) => $field->toArray())->all(),
        ]);
    }

    public function update(EventRequest $request, Event $event, EventAuthoring $authoring): RedirectResponse
    {
        $authoring->save($event, $request->eventInput());

        Inertia::flash('success', 'Event saved.');

        return redirect()->route('events.show', $event);
    }

    public function destroy(Event $event, Staffing $staffing): RedirectResponse
    {
        Gate::authorize('delete', $event);

        $staffing->remove($event);

        Inertia::flash('success', "{$event->name} was deleted.");

        return redirect('/events');
    }

    /**
     * The FIRs the signed-in user may add events to, plus the edited event's own FIR, which
     * saving it there again doesn't need the right to add events to (see EventRequest).
     *
     * @param  Event|null  $event  The event being edited, or null on the create page.
     * @return list<array{id: int, icao: string, name: string}>
     */
    private function firs(?Event $event = null): array
    {
        return Fir::query()->orderBy('icao')->get(['id', 'icao', 'name'])
            ->filter(fn (Fir $fir) => $event?->fir()->is($fir) || Gate::allows('create', [Event::class, $fir]))
            ->values()
            ->toArray();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function types(): array
    {
        return EventType::query()->orderBy('name')->get(['id', 'name'])->toArray();
    }
}
