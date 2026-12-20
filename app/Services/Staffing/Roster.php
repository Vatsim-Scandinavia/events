<?php

namespace App\Services\Staffing;

use App\Enums\RosterState;
use App\Enums\StaffingMode;
use App\Models\EventOccurrence;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who works which position, and when, on an Occurrence, as someone may see it. Every place
 * that shows a Roster (the Event page, the staffing planner, the public API, Discord, Control
 * Center) reads it from here, so none of them can show more than the others:
 *
 * - A Draft's Roster shows only to those who can see the Draft or manage its staffing.
 * - Under Open Booking, every Shift shows, booked or open. A position with no Shifts has
 *   nothing to book, so nothing of it shows.
 * - Under Open Interest, the Shifts with a Controller show once the Roster is published, and
 *   before that to staff who can see staffing (see EventPolicy).
 *
 * Items come in the order staff set for positions, then by start, each with its Section.
 */
class Roster
{
    /**
     * @param  Collection<int, RosterItem>  $items
     */
    private function __construct(
        private RosterState $state,
        private Collection $items,
    ) {}

    /**
     * The Roster of the date, for a viewer, or for the public when there's none.
     */
    public static function of(EventOccurrence $occurrence, ?User $viewer = null): self
    {
        $event = $occurrence->event;

        $state = match (true) {
            $event->isDraft() && ! $viewer?->can('view', $event) && ! $viewer?->can('manageStaffing', $event) => RosterState::Draft,
            $event->staffing_mode === StaffingMode::None => RosterState::NotStaffed,
            $event->staffing_mode === StaffingMode::OpenInterest
                && ! $occurrence->isRosterPublished()
                && ! $viewer?->can('viewStaffing', $event) => RosterState::Unpublished,
            default => RosterState::Shown,
        };

        if ($state !== RosterState::Shown) {
            return new self($state, collect());
        }

        return new self($state, self::shifts($occurrence));
    }

    public function state(): RosterState
    {
        return $this->state;
    }

    /**
     * What's on the Roster, empty unless it's shown.
     *
     * @return Collection<int, RosterItem>
     */
    public function items(): Collection
    {
        return $this->items;
    }

    /**
     * The date's Shifts, by position, then by start. An open Shift shows only when it comes from
     * a Shift Template, so Controllers can book it; under Open Interest a Shift without a
     * Controller is for staff in the planner alone.
     *
     * @return Collection<int, RosterItem>
     */
    private static function shifts(EventOccurrence $occurrence): Collection
    {
        $event = $occurrence->event;
        $positions = $event->positions;
        $sections = $event->sectionsFor($positions);
        $order = $positions->pluck('id')->flip();
        $positions = $positions->keyBy('id');

        return $occurrence->shifts()->chaperone('occurrence')->with('user')->get()
            ->filter(fn (Shift $shift) => $shift->hasController() || $shift->hasTemplate())
            ->sortBy([
                fn (Shift $a, Shift $b) => $order[$a->event_position_id] <=> $order[$b->event_position_id],
                fn (Shift $a, Shift $b) => $a->starts_at <=> $b->starts_at,
            ])
            ->map(fn (Shift $shift) => new RosterItem($shift, $positions[$shift->event_position_id], $sections[$shift->event_position_id], $shift->starts_at, $shift->ends_at))
            ->values();
    }
}
