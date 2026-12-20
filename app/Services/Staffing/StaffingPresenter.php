<?php

namespace App\Services\Staffing;

use App\Enums\RosterState;
use App\Enums\StaffingMode;
use App\Models\Availability;
use App\Models\Event;
use App\Models\EventOccurrence;
use App\Models\EventPosition;
use App\Models\EventSection;
use App\Models\Shift;
use App\Models\ShiftTemplate;
use App\Models\StaffingInterest;
use App\Models\User;
use App\Services\Auth\Controllers;
use App\Services\DisplayTime;
use App\Services\Integrations\Integrations;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Shapes staffing data for the pages, applying who may see what:
 *
 * - Both pages' shifts and roster are the date's Roster, as the viewer may see it (see
 *   Roster).
 * - Interest is visible only to the controller who showed it, and to Users who can view or manage
 *   the event's staffing.
 * - Notes from Integrations (see StaffingNotes) are for Users who can view or manage the event's
 *   staffing, and the controller they're about.
 *
 * Positions and Shifts come in the order staff set, each with the Section it falls under, so
 * the pages can show a heading wherever the Section changes. The planner shows Open Booking
 * Events' Shift Templates, with the Controller each has on the date.
 */
class StaffingPresenter
{
    public function __construct(
        private DisplayTime $display,
        private Integrations $integrations,
        private Controllers $controllers,
    ) {}

    /**
     * Staffing as shown on the public event page.
     *
     * @return array<string, mixed>
     */
    public function forEventPage(Event $event, EventOccurrence $occurrence, ?User $viewer): array
    {
        $eligibility = StaffingEligibility::for($occurrence, $viewer);
        $canSeeAsStaff = $eligibility->seesStaffingAsStaff();
        $roster = Roster::of($occurrence, $viewer);
        $notes = $viewer !== null ? $this->notes($occurrence) : [];
        // A controller hears what they should know before working each position.
        $positionNotes = $eligibility->isController() ? $this->positionNotes($viewer, $event) : [];

        $staffing = [
            'mode' => $event->staffing_mode->value,
            // Staff see a Draft's staffing, but controllers can't staff it until it's published.
            'draft' => $event->isDraft(),
            'canManage' => $eligibility->canManage(),
            'viewer' => [
                'signedIn' => $viewer !== null,
                'eligible' => $eligibility->isController(),
            ],
            'occurrence' => $this->occurrence($occurrence),
            'occurrences' => $event->occurrences->map(fn (EventOccurrence $item) => $this->occurrence($item))->all(),
        ];

        return match ($event->staffing_mode) {
            StaffingMode::Shifts => [
                ...$staffing,
                // Why the viewer can't book here, if they can't, so the page explains it.
                'booking' => ['refusal' => $eligibility->toBook()?->toArray()],
                'positions' => $roster->items()
                    ->groupBy(fn (RosterItem $item) => $item->position->id)
                    ->map(fn (Collection $items) => [
                        ...$this->position($items->first()->position, $items->first()->section, $positionNotes),
                        'shifts' => $items->map(fn (RosterItem $item) => $this->shift($item, $occurrence, $viewer, $notes, $canSeeAsStaff))->all(),
                    ])
                    ->values()
                    ->all(),
            ],
            StaffingMode::OpenInterest => [
                ...$staffing,
                'positions' => $this->positions($event, $positionNotes),
                'interest' => [
                    'state' => $occurrence->interestPeriodState(),
                    // Why the viewer can't show interest here, if they can't, so the page explains it.
                    'refusal' => $eligibility->toShowInterest()?->toArray(),
                    'opensAt' => $this->moment($occurrence->interestOpensAt()),
                    'closesAt' => $this->moment($occurrence->interestClosesAt()),
                    'mine' => $viewer ? $this->interest($occurrence->interests()->where('user_id', $viewer->id)->first()) : null,
                    'all' => $canSeeAsStaff ? $this->interests($occurrence) : null,
                ],
                'rosterPublished' => $occurrence->isRosterPublished(),
                'roster' => $roster->state() === RosterState::Shown
                    ? $roster->items()
                        ->filter(fn (RosterItem $item) => $item->controller() !== null)
                        ->map(fn (RosterItem $item) => $this->rosterShift($item, $occurrence, $viewer, $notes, $canSeeAsStaff))
                        ->values()
                        ->all()
                    : null,
            ],
            default => $staffing,
        };
    }

    /**
     * Everything Users who can manage staffing need to set it up and plan it for an occurrence.
     *
     * @return array<string, mixed>
     */
    public function forStaff(Event $event, EventOccurrence $occurrence, User $viewer): array
    {
        // Every position, even one with no shifts yet, to lay out the planner.
        $positions = $event->positions->load('shiftTemplates');
        $sections = $event->sectionsFor($positions);
        $roster = Roster::of($occurrence, $viewer);
        $copies = $occurrence->shifts()->chaperone('occurrence')->whereNotNull('shift_template_id')->with('user')->get()->keyBy('shift_template_id');
        $upcomingBookings = $this->upcomingBookings($event);
        $notes = $this->notes($occurrence);

        return [
            'settings' => [
                'mode' => $event->staffing_mode->value,
                'interestOpensHours' => $event->interest_opens_hours,
                'interestClosesHours' => $event->interest_closes_hours,
            ],
            'occurrence' => [
                ...$this->occurrence($occurrence),
                'interestState' => $occurrence->interestPeriodState(),
                'interestOpensAt' => $this->moment($occurrence->interestOpensAt()),
                'rosterPublished' => $occurrence->isRosterPublished(),
                'rosterArchived' => $occurrence->isRosterArchived(),
                // A Draft's roster can be laid but not published until the event is.
                'eventDraft' => $event->isDraft(),
                'startsAt' => $occurrence->starts_at->utc()->toIso8601String(),
                // The planner works out clock times itself, but names the zone as the rest of the Hub does.
                'zone' => $this->display->suffix($occurrence->starts_at),
                'durationMinutes' => (int) $occurrence->starts_at->diffInMinutes($occurrence->ends_at),
            ],
            'positions' => $positions->map(fn (EventPosition $position) => [
                ...$this->position($position, $sections[$position->id] ?? null),
                'shifts' => $position->shiftTemplates
                    ->map(fn (ShiftTemplate $template) => $this->shiftTemplate($template, $copies->get($template->id), $occurrence, $viewer, $notes, $upcomingBookings))
                    ->all(),
            ])->all(),
            // Every Section, even one with no positions under it, to lay out the planner.
            'sections' => $event->sections->map(fn (EventSection $section) => [
                'id' => $section->id,
                'label' => $section->label,
                'sort' => $section->sort,
            ])->all(),
            'interests' => $this->interests($occurrence),
            'roster' => $roster->items()
                ->reject(fn (RosterItem $item) => $item->hasTemplate())
                ->map(fn (RosterItem $item) => $this->rosterShift($item, $occurrence, $viewer, $notes, true))
                ->values()
                ->all(),
            'positionRules' => StaffingPlan::positionRules(),
            'controllers' => $this->controllers->controllersFor($event)->get()->sortBy(fn (User $user) => mb_strtolower($user->displayName()))->values()
                ->map(fn (User $user) => $this->controller($user))->all(),
        ];
    }

    /**
     * A Shift on the date, with who booked it.
     *
     * @param  array<string, list<string>>  $notes
     * @return array<string, mixed>
     */
    private function shift(RosterItem $item, EventOccurrence $occurrence, ?User $viewer, array $notes, bool $asStaff): array
    {
        return [
            'id' => $item->shift->id,
            'time' => $this->display->range($item->startsAt, $item->endsAt),
            'startOffset' => (int) $occurrence->starts_at->diffInMinutes($item->startsAt),
            'endOffset' => (int) $occurrence->starts_at->diffInMinutes($item->endsAt),
            'booking' => $this->booking($item->shift, $viewer, $notes, $asStaff),
        ];
    }

    /**
     * A Shift Template for the planner, with who booked its Shift on the date, and how many of
     * its Shifts are booked on dates that haven't started, which moving or removing it unbooks.
     * Its time is the Shift's own where there is one, so a past date shows when it really was.
     *
     * @param  ShiftTemplate  $template
     * @param  ?Shift  $copy  Its Shift on the date, if the date has one.
     * @param  EventOccurrence  $occurrence
     * @param  User  $viewer
     * @param  array<string, list<string>>  $notes
     * @param  Collection<int, int>  $upcomingBookings  Bookings on dates that haven't started, by Shift Template id.
     * @return array<string, mixed>
     */
    private function shiftTemplate(ShiftTemplate $template, ?Shift $copy, EventOccurrence $occurrence, User $viewer, array $notes, Collection $upcomingBookings): array
    {
        return [
            'id' => $template->id,
            'time' => $copy
                ? $this->display->range($copy->starts_at, $copy->ends_at)
                : $this->display->range($occurrence->starts_at->addMinutes($template->starts_offset), $occurrence->starts_at->addMinutes($template->ends_offset)),
            'startOffset' => $template->starts_offset,
            'endOffset' => $template->ends_offset,
            'booking' => $copy ? $this->booking($copy, $viewer, $notes, true) : null,
            'upcomingBookings' => (int) $upcomingBookings->get($template->id, 0),
        ];
    }

    /**
     * @return Collection<int, int>
     */
    private function upcomingBookings(Event $event): Collection
    {
        return Shift::query()
            ->whereIn('event_occurrence_id', $event->occurrences()->where('starts_at', '>', now())->select('id'))
            ->whereNotNull('shift_template_id')
            ->whereNotNull('user_id')
            ->groupBy('shift_template_id')
            ->selectRaw('shift_template_id, count(*) as bookings')
            ->toBase()
            ->pluck('bookings', 'shift_template_id');
    }

    /**
     * @param  array<string, list<string>>  $notes
     * @return array<string, mixed>|null
     */
    private function booking(Shift $shift, ?User $viewer, array $notes, bool $asStaff): ?array
    {
        if (! $shift->hasController()) {
            return null;
        }

        $isMine = $viewer !== null && $shift->user_id === $viewer->id;

        return [
            'controller' => $this->controller($shift->user),
            'isMine' => $isMine,
            'canCancel' => ! $shift->isArchived() && (bool) $viewer?->can('deleteBooking', $shift),
            'notes' => $this->notesAbout("shift:{$shift->id}", $shift->user_id, $viewer, $notes, $asStaff),
        ];
    }

    /**
     * Every position, in order, for the controller picking which they'd like to work.
     *
     * @param  array<int, string>  $notes  What the controller should know before working each, by position id.
     * @return list<array<string, mixed>>
     */
    private function positions(Event $event, array $notes): array
    {
        $sections = $event->sectionsFor($event->positions);

        return $event->positions->map(fn (EventPosition $position) => $this->position($position, $sections[$position->id], $notes))->all();
    }

    /**
     * @param  ?EventSection  $section  The Section the position falls under.
     * @param  array<int, string>  $notes  What the controller should know before working each position, by its id.
     * @return array<string, mixed>
     */
    private function position(EventPosition $position, ?EventSection $section, array $notes = []): array
    {
        return [
            'id' => $position->id,
            'callsign' => $position->callsign,
            'frequency' => $position->frequency,
            'sort' => $position->sort,
            'section' => $this->section($section),
            'note' => $notes[$position->id] ?? null,
        ];
    }

    /**
     * @return array{id: int, label: string}|null
     */
    private function section(?EventSection $section): ?array
    {
        return $section ? ['id' => $section->id, 'label' => $section->label] : null;
    }

    /**
     * What Integrations have to say about the date's Shifts.
     *
     * @return array<string, list<string>>
     */
    private function notes(EventOccurrence $occurrence): array
    {
        return array_merge_recursive(...array_map(fn (StaffingNotes $source) => $source->staffingNotes($occurrence), $this->integrations->staffingNotes()) ?: [[]]);
    }

    /**
     * What Integrations have to say about one Shift, for staff and for the controller who works it.
     *
     * @param  string  $key  The note's key, as `shift:{id}`.
     * @param  int  $controllerId  The CID of the controller who works it.
     * @param  ?User  $viewer  Who is looking, if anyone is signed in.
     * @param  array<string, list<string>>  $notes  Every note on the date, by key.
     * @param  bool  $asStaff  Whether the viewer sees staffing as staff do.
     * @return list<string>
     */
    private function notesAbout(string $key, int $controllerId, ?User $viewer, array $notes, bool $asStaff): array
    {
        if (! $asStaff && $controllerId !== $viewer?->id) {
            return [];
        }

        return $notes[$key] ?? [];
    }

    /**
     * What Integrations have to say to the controller about the event's positions, by position id.
     * When several have a note on the same one, the first is shown.
     *
     * @return array<int, string>
     */
    private function positionNotes(User $controller, Event $event): array
    {
        $notes = [];

        foreach ($this->integrations->staffingNotes() as $source) {
            $notes += $source->positionNotes($controller, $event->positions);
        }

        return $notes;
    }

    /**
     * Everyone's interest in the occurrence, by when they're first available.
     *
     * @return list<array<string, mixed>>
     */
    private function interests(EventOccurrence $occurrence): array
    {
        return $occurrence->interests()->with(['user', 'positions', 'availabilities'])->get()
            ->sortBy(fn (StaffingInterest $interest) => $interest->availabilities->first()?->starts_at)
            ->values()
            ->map(fn (StaffingInterest $interest) => [
                ...$this->interest($interest),
                'controller' => $this->controller($interest->user),
            ])->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function interest(?StaffingInterest $interest): ?array
    {
        if (! $interest) {
            return null;
        }

        return [
            'id' => $interest->id,
            'positionIds' => $interest->positions->pluck('id')->all(),
            'callsigns' => $interest->positions->pluck('callsign')->all(),
            'availabilities' => $interest->availabilities->map(fn (Availability $availability) => [
                'from' => $this->display->time($availability->starts_at),
                'until' => $this->display->time($availability->ends_at),
                'time' => $this->display->range($availability->starts_at, $availability->ends_at),
                'fromOffset' => (int) $interest->occurrence->starts_at->diffInMinutes($availability->starts_at),
                'untilOffset' => (int) $interest->occurrence->starts_at->diffInMinutes($availability->ends_at),
            ])->all(),
            'notes' => $interest->notes,
        ];
    }

    /**
     * @param  array<string, list<string>>  $notes
     * @return array<string, mixed>
     */
    private function rosterShift(RosterItem $item, EventOccurrence $occurrence, ?User $viewer, array $notes, bool $asStaff): array
    {
        $shift = $item->shift;

        return [
            'id' => $shift->id,
            'positionId' => $item->position->id,
            'callsign' => $item->position->callsign,
            'section' => $this->section($item->section),
            'controller' => $this->controller($shift->user),
            'time' => $this->display->range($shift->starts_at, $shift->ends_at),
            'startOffset' => (int) $occurrence->starts_at->diffInMinutes($shift->starts_at),
            'endOffset' => (int) $occurrence->starts_at->diffInMinutes($shift->ends_at),
            'notes' => $this->notesAbout("shift:{$shift->id}", $shift->user_id, $viewer, $notes, $asStaff),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function controller(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->displayName(),
            'cid' => $user->id,
            // Whether the CID goes beside the name; not when the name shown is the CID.
            'showCid' => $user->showsCidBesideName(),
            'rating' => $user->rating?->label(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function occurrence(EventOccurrence $occurrence): array
    {
        return [
            'id' => $occurrence->id,
            'date' => $this->display->date($occurrence->starts_at, 'D j M Y'),
            'time' => $this->display->range($occurrence->starts_at, $occurrence->ends_at),
            'hasStarted' => $occurrence->hasStarted(),
            'hasEnded' => $occurrence->hasEnded(),
            'cancelled' => $occurrence->isCancelled(),
        ];
    }

    private function moment(CarbonImmutable $moment): string
    {
        return $this->display->moment($moment);
    }
}
