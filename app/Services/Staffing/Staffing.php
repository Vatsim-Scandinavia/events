<?php

namespace App\Services\Staffing;

use App\Enums\StaffingMode;
use App\Events\EventPublished;
use App\Events\StaffingChanged;
use App\Models\Event;
use App\Models\EventOccurrence;
use App\Models\Shift;
use App\Models\ShiftTemplate;
use App\Models\StaffingInterest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every Staffing change goes through here. Each one runs in one transaction and announces
 * StaffingChanged once it's committed, exactly once, with every date it touched; one that's
 * refused announces nothing. A change made inside another (publishing the roster while
 * saving the plan) is announced with it.
 *
 * Rescheduling announces every date of the event, even when none moved, which is also how
 * Integrations hear that an event's details were edited.
 */
class Staffing
{
    /** @var array<int, true>|null The dates touched by the change in progress, or null outside one. */
    private ?array $touched = null;

    public function __construct(
        private ShiftBookings $shiftBookings,
        private StaffingPlan $staffingPlan,
        private EventSchedule $eventSchedule,
    ) {}

    /**
     * @throws AuthorizationException when the user isn't an eligible controller
     * @throws ValidationException when the Shift can't be booked
     */
    public function book(User $user, Shift $shift): Shift
    {
        return $this->change(function () use ($user, $shift) {
            $booked = $this->shiftBookings->book($user, $shift);
            $this->touch($shift->occurrence);

            return $booked;
        });
    }

    /**
     * Opens a booked Shift again. Who may is decided by ShiftPolicy::deleteBooking.
     *
     * @throws ValidationException when the Shift was assigned rather than booked, or is archived
     */
    public function unbook(Shift $shift): void
    {
        if (! $shift->hasTemplate()) {
            throw ValidationException::withMessages(['booking' => 'This shift is assigned by staff, so it can only change on the staffing page.']);
        }

        if ($shift->isArchived()) {
            throw ValidationException::withMessages(['booking' => 'Bookings are archived once the event has ended.']);
        }

        $this->change(function () use ($shift) {
            $this->touch($shift->occurrence);
            $shift->update(['user_id' => null]);
        });
    }

    /**
     * Saves the positions plus their Shift Templates or the Roster, as planned on the staffing
     * page, and publishes the Roster too when the plan asks for it. Shift Templates apply to every
     * date, so every date counts as touched.
     *
     * @param  Event  $event
     * @param  EventOccurrence  $occurrence
     * @param  array{
     *     positions: list<array{kind?: string, key?: int, callsign?: string, frequency?: string|null, id?: int|null, label?: string}>,
     *     shifts?: list<array{id?: int|null, position: int, start: int, end: int}>,
     *     roster?: list<array{id?: int|null, position: int, user_id: int, start: int, end: int}>,
     *     publish?: bool,
     * }  $plan
     * @return void
     *
     * @throws ValidationException when the plan breaks a staffing rule; nothing is saved
     */
    public function savePlan(Event $event, EventOccurrence $occurrence, array $plan): void
    {
        $this->change(function () use ($event, $occurrence, $plan) {
            // Checked against the mode it has now, so it can't land after a switch has cleared that mode's data.
            if ($this->lockStaffingOf($event)->staffing_mode !== $event->staffing_mode) {
                throw ValidationException::withMessages(['plan' => 'How controllers staff this event was just changed. Reload the page and try again.']);
            }

            $rosterSaved = $this->staffingPlan->save($event, $occurrence, $plan);

            if ($rosterSaved && ($plan['publish'] ?? false)) {
                $this->publishRoster($occurrence);
            }

            $this->touchEvent($event);
        });
    }

    /**
     * Shows the roster to everyone. Its entries are saved with the rest of the staffing plan.
     *
     * @throws ValidationException
     */
    public function publishRoster(EventOccurrence $occurrence): void
    {
        $this->ensureRosterEditable($occurrence);

        // Staff can lay the roster on a Draft, but controllers would be told about an event they can't see.
        if ($occurrence->event->isDraft()) {
            throw ValidationException::withMessages(['roster' => 'Publish the event before its roster.']);
        }

        $this->change(function () use ($occurrence) {
            $occurrence->update(['roster_published_at' => $occurrence->roster_published_at ?? now()]);
            $this->touch($occurrence);
        });
    }

    /**
     * @throws ValidationException
     */
    public function unpublishRoster(EventOccurrence $occurrence): void
    {
        $this->ensureRosterEditable($occurrence);

        $this->change(function () use ($occurrence) {
            $occurrence->update(['roster_published_at' => null]);
            $this->touch($occurrence);
        });
    }

    /**
     * Sets how the event is staffed and when interest opens and closes. Switching the mode
     * clears data that belongs to the old one, so it can't resurface if staff switch back:
     *
     * - Shift Templates.
     * - Shifts and interest on dates that haven't ended. Past Rosters stay as a record.
     * - Positions and Sections too, when staffing is switched off.
     *
     * Only switching the mode changes who works when, so changing just the hours announces nothing.
     */
    public function configure(Event $event, StaffingMode $mode, int $interestOpensHours, int $interestClosesHours): void
    {
        $this->change(function () use ($event, $mode, $interestOpensHours, $interestClosesHours) {
            $switching = $this->lockStaffingOf($event)->staffing_mode !== $mode;

            $event->update(['interest_opens_hours' => $interestOpensHours, 'interest_closes_hours' => $interestClosesHours]);

            if (! $switching) {
                return;
            }

            $this->clearStaffingFor($event, $mode);
            $event->update(['staffing_mode' => $mode]);
            $this->touchEvent($event);
        });
    }

    /**
     * Applies a plan from EventSchedule::plan(): moves existing dates, adds new ones and
     * removes the upcoming ones that were left out, with their staffing.
     *
     * @param  Collection<int, array{id: int|null, starts_at: CarbonImmutable, ends_at: CarbonImmutable}>  $planned
     */
    public function reschedule(Event $event, Collection $planned): void
    {
        $this->change(function () use ($event, $planned) {
            // Before and after, so the dates removed and the ones added both count.
            $this->touchEvent($event);
            $this->eventSchedule->save($event, $planned);
            $this->touchEvent($event);
        });
    }

    /**
     * Cancels a date, or the whole event. Nothing is deleted: Shifts and interest stay so a
     * restored one picks up where it was.
     *
     * @throws ValidationException when the date has started, or every date of the event is over
     */
    public function cancel(Event|EventOccurrence $cancelled): void
    {
        if ($cancelled instanceof Event && $cancelled->occurrences->every(fn (EventOccurrence $occurrence) => $occurrence->hasEnded())) {
            throw ValidationException::withMessages(['cancel' => 'All of this event’s dates are already over.']);
        }

        if ($cancelled instanceof EventOccurrence && $cancelled->hasStarted()) {
            throw ValidationException::withMessages(['cancel' => 'This date has already started, so it can’t be cancelled.']);
        }

        $this->change(function () use ($cancelled) {
            $cancelled->update(['cancelled_at' => $cancelled->cancelled_at ?? now()]);
            $this->touchCancellable($cancelled);
        });
    }

    /**
     * @throws ValidationException when the date has started or the whole event is cancelled
     */
    public function restore(Event|EventOccurrence $restored): void
    {
        if ($restored instanceof EventOccurrence) {
            $this->ensureRestorable($restored);
        }

        $this->change(function () use ($restored) {
            $restored->update(['cancelled_at' => null]);
            $this->touchCancellable($restored);
        });
    }

    /**
     * Makes a Draft visible to everyone. Publishing is one-way, and publishing again keeps
     * when it was first published, even when two requests publish at once.
     *
     * @return bool whether this call published it, rather than it already being published
     */
    public function publish(Event $event): bool
    {
        return $this->change(function () use ($event) {
            $published = Event::query()->whereKey($event->getKey())->whereNull('published_at')->update(['published_at' => now()]) > 0;

            $event->forceFill(['published_at' => Event::query()->whereKey($event->getKey())->value('published_at')])->syncOriginal();

            if (! $published) {
                return false;
            }

            $this->touchEvent($event);
            EventPublished::dispatch($event);

            return true;
        });
    }

    /**
     * Deletes the event with its dates and staffing, and announces those dates, which are gone
     * by then, so Integrations can take down what they put up for them.
     */
    public function remove(Event $event): void
    {
        $this->change(function () use ($event) {
            $this->touchEvent($event);
            $event->delete();
        });
    }

    /**
     * Runs a write in one transaction, then announces every date it touched. A write inside
     * another folds into it, so the outer one announces for both.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $write
     * @return TResult
     */
    private function change(callable $write): mixed
    {
        if ($this->touched !== null) {
            return $write();
        }

        $this->touched = [];

        try {
            $result = DB::transaction($write);

            if ($this->touched !== []) {
                StaffingChanged::dispatch(array_keys($this->touched));
            }

            return $result;
        } finally {
            $this->touched = null;
        }
    }

    private function touch(EventOccurrence $occurrence): void
    {
        $this->touched[$occurrence->id] = true;
    }

    private function touchEvent(Event $event): void
    {
        foreach ($event->occurrences()->pluck('id') as $id) {
            $this->touched[$id] = true;
        }
    }

    private function touchCancellable(Event|EventOccurrence $cancellable): void
    {
        $cancellable instanceof Event
            ? $this->touchEvent($cancellable)
            : $this->touch($cancellable);
    }

    /**
     * Saving the staffing plan and switching the mode take turns on the event's row, so
     * neither can undo the other halfway through.
     */
    private function lockStaffingOf(Event $event): Event
    {
        return Event::query()->lockForUpdate()->findOrFail($event->id);
    }

    private function clearStaffingFor(Event $event, StaffingMode $mode): void
    {
        ShiftTemplate::query()->whereIn('event_position_id', $event->positions()->select('id'))->delete();

        $upcoming = $event->occurrences()->where('ends_at', '>', now())->pluck('id');
        StaffingInterest::query()->whereIn('event_occurrence_id', $upcoming)->delete();
        Shift::query()->whereIn('event_occurrence_id', $upcoming)->delete();
        $event->occurrences()->whereKey($upcoming)->update(['roster_published_at' => null]);

        if ($mode === StaffingMode::None) {
            $event->positions()->delete();
            $event->sections()->delete();
        }
    }

    /**
     * @throws ValidationException when the event has no roster or it has been archived
     */
    private function ensureRosterEditable(EventOccurrence $occurrence): void
    {
        if ($occurrence->event->staffing_mode !== StaffingMode::OpenInterest) {
            throw ValidationException::withMessages(['roster' => 'Only open-interest events have a roster.']);
        }

        if ($occurrence->isRosterArchived()) {
            throw ValidationException::withMessages(['roster' => 'The event has ended, so its roster is archived.']);
        }
    }

    /**
     * @throws ValidationException when the date has started or the whole event is cancelled
     */
    private function ensureRestorable(EventOccurrence $occurrence): void
    {
        if ($occurrence->hasStarted()) {
            throw ValidationException::withMessages(['cancel' => 'This date has already started, so it can’t be restored.']);
        }

        if ($occurrence->event->isCancelled()) {
            throw ValidationException::withMessages(['cancel' => 'The whole event is cancelled. Restore the event first.']);
        }
    }
}
