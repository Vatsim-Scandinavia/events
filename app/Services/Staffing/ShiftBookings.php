<?php

namespace App\Services\Staffing;

use App\Enums\BookingRefusal;
use App\Enums\StaffingMode;
use App\Models\EventOccurrence;
use App\Models\PositionShift;
use App\Models\ShiftBooking;
use App\Models\User;
use App\Services\DisplayTime;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Controllers booking pre-defined shifts, first come, first served.
 */
class ShiftBookings
{
    /**
     * Why someone can't book shifts on the date right now, or null when they can. Reasons
     * about the date come first, so the page explains those before asking anyone to sign in.
     */
    public function refusal(?User $user, EventOccurrence $occurrence): ?BookingRefusal
    {
        $event = $occurrence->event;

        return match (true) {
            $event->isDraft() => BookingRefusal::Draft,
            $event->staffing_mode !== StaffingMode::Shifts => BookingRefusal::NotShifts,
            $occurrence->hasStarted() => BookingRefusal::Started,
            $occurrence->isCancelled() => BookingRefusal::Cancelled,
            // For now controllers only book the next date; the one after opens once it is over.
            $event->occurrenceToShow()?->isNot($occurrence) => BookingRefusal::NotNextDate,
            $user === null => BookingRefusal::SignInNeeded,
            ! $user->can('staff', $event) => BookingRefusal::NotController,
            default => null,
        };
    }

    /**
     * Writes the booking without announcing it. Call it through Staffing::book, whose
     * transaction holds the lock on the controller until the booking is in.
     *
     * @throws AuthorizationException when the user isn't an eligible controller
     * @throws ValidationException when the shift can't be booked
     */
    public function book(User $user, PositionShift $shift, EventOccurrence $occurrence): ShiftBooking
    {
        if ($shift->position->event_id !== $occurrence->event_id) {
            throw ValidationException::withMessages(['booking' => 'That shift belongs to a different event.']);
        }

        if ($refusal = $this->refusal($user, $occurrence)) {
            $this->refuse($refusal);
        }

        $startsAt = $shift->startsAtFor($occurrence);
        $endsAt = $shift->endsAtFor($occurrence);

        // Serialise a controller's bookings so two simultaneous requests can't both pass the overlap check.
        User::query()->whereKey($user->id)->lockForUpdate()->first();

        $taken = ShiftBooking::query()
            ->where('position_shift_id', $shift->id)
            ->where('event_occurrence_id', $occurrence->id)
            ->exists();

        if ($taken) {
            $this->alreadyBooked();
        }

        $clash = $user->shiftBookings()
            ->with(['shift.position', 'occurrence'])
            ->whereHas('occurrence', fn ($query) => $query->where('ends_at', '>', now()))
            ->get()
            ->first(fn (ShiftBooking $booking) => $booking->shift->startsAtFor($booking->occurrence)->lessThan($endsAt)
                && $booking->shift->endsAtFor($booking->occurrence)->greaterThan($startsAt));

        if ($clash) {
            $callsign = $clash->shift->position->callsign;

            throw ValidationException::withMessages([
                'booking' => "This shift overlaps your booking on {$callsign} ("
                    .DisplayTime::for($user)->range($clash->shift->startsAtFor($clash->occurrence), $clash->shift->endsAtFor($clash->occurrence)).').',
            ]);
        }

        try {
            return ShiftBooking::create([
                'position_shift_id' => $shift->id,
                'event_occurrence_id' => $occurrence->id,
                'user_id' => $user->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Someone booked it between the check above and this insert.
            $this->alreadyBooked();
        }
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    private function refuse(BookingRefusal $refusal): never
    {
        if ($refusal === BookingRefusal::SignInNeeded || $refusal === BookingRefusal::NotController) {
            throw new AuthorizationException('Only controllers can book shifts.');
        }

        throw ValidationException::withMessages(['booking' => match ($refusal) {
            BookingRefusal::Draft => 'This event isn’t published yet.',
            BookingRefusal::NotShifts => 'This event does not use shift booking.',
            BookingRefusal::Started => 'Booking closed when the event started.',
            BookingRefusal::Cancelled => 'This date has been cancelled.',
            BookingRefusal::NotNextDate => 'Shifts can only be booked for the next date of this event.',
        }]);
    }

    private function alreadyBooked(): never
    {
        throw ValidationException::withMessages(['booking' => 'Someone else has already booked this shift.']);
    }
}
