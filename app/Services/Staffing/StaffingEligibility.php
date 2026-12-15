<?php

namespace App\Services\Staffing;

use App\Enums\StaffingMode;
use App\Enums\StaffingRefusal;
use App\Models\EventOccurrence;
use App\Models\User;
use App\Services\DisplayTime;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * What someone may do with staffing on an Occurrence, and why not when they may not. Booking
 * a shift, showing Staffing Interest and withdrawing it are decided here, and nowhere else, so
 * the page that explains a refusal and the request that enforces it can't disagree:
 *
 * - Reasons about the date come before reasons about the person, so the page explains those
 *   before asking anyone to sign in.
 * - Controllers only staff the Event's next date for now; the one after opens once it is over.
 * - Withdrawing interest only needs the Interest Period to be open: it harms nobody, even on a cancelled date.
 *
 * Who counts as a Controller, or as staff, is still decided by EventPolicy; this asks it once.
 */
class StaffingEligibility
{
    private ?bool $isController = null;

    private ?bool $canManage = null;

    private ?bool $seesStaffingAsStaff = null;

    private function __construct(
        private EventOccurrence $occurrence,
        private ?User $viewer,
    ) {}

    /**
     * What the viewer may do on the date, or the public when nobody's signed in.
     */
    public static function for(EventOccurrence $occurrence, ?User $viewer = null): self
    {
        return new self($occurrence, $viewer);
    }

    public function toBook(): ?Refusal
    {
        $event = $this->occurrence->event;

        $reason = match (true) {
            $event->isDraft() => StaffingRefusal::Draft,
            $event->staffing_mode !== StaffingMode::Shifts => StaffingRefusal::OtherMode,
            $this->occurrence->hasStarted() => StaffingRefusal::Started,
            $this->occurrence->isCancelled() => StaffingRefusal::Cancelled,
            $this->isNotTheNextDate() => StaffingRefusal::NotNextDate,
            default => $this->personRefusal(),
        };

        return $reason ? new Refusal($reason, $this->bookingMessage($reason)) : null;
    }

    public function toShowInterest(): ?Refusal
    {
        $event = $this->occurrence->event;

        $reason = match (true) {
            $event->isDraft() => StaffingRefusal::Draft,
            $event->staffing_mode !== StaffingMode::OpenInterest => StaffingRefusal::OtherMode,
            $this->occurrence->isCancelled() => StaffingRefusal::Cancelled,
            default => $this->interestPeriodRefusal()
                ?? ($this->isNotTheNextDate() ? StaffingRefusal::NotNextDate : $this->personRefusal()),
        };

        return $reason ? new Refusal($reason, $this->interestMessage($reason)) : null;
    }

    public function toWithdrawInterest(): ?Refusal
    {
        $reason = match (true) {
            $this->occurrence->event->staffing_mode !== StaffingMode::OpenInterest => StaffingRefusal::OtherMode,
            default => $this->interestPeriodRefusal() ?? $this->personRefusal(),
        };

        return $reason ? new Refusal($reason, $this->interestMessage($reason)) : null;
    }

    /**
     * @throws AuthorizationException when they aren't an eligible controller
     * @throws ValidationException when the date can't be booked
     */
    public function ensureCanBook(): void
    {
        $this->ensure($this->toBook(), 'booking');
    }

    /**
     * @throws AuthorizationException when they aren't an eligible controller
     * @throws ValidationException when the date doesn't take interest now
     */
    public function ensureCanShowInterest(): void
    {
        $this->ensure($this->toShowInterest(), 'interest');
    }

    /**
     * @throws AuthorizationException when they aren't an eligible controller
     * @throws ValidationException when the Interest Period isn't open
     */
    public function ensureCanWithdrawInterest(): void
    {
        $this->ensure($this->toWithdrawInterest(), 'interest');
    }

    /**
     * Whether the viewer may control on the Event at all, whatever the date.
     */
    public function isController(): bool
    {
        return $this->isController ??= (bool) $this->viewer?->can('staff', $this->occurrence->event);
    }

    public function canManage(): bool
    {
        return $this->canManage ??= (bool) $this->viewer?->can('manageStaffing', $this->occurrence->event);
    }

    /**
     * Whether the viewer may see staffing as those who manage it do, even without being able to
     * change anything.
     */
    public function seesStaffingAsStaff(): bool
    {
        return $this->seesStaffingAsStaff ??= (bool) $this->viewer?->can('viewStaffing', $this->occurrence->event);
    }

    private function isNotTheNextDate(): bool
    {
        return (bool) $this->occurrence->event->occurrenceToShow()?->isNot($this->occurrence);
    }

    private function interestPeriodRefusal(): ?StaffingRefusal
    {
        return match ($this->occurrence->interestPeriodState()) {
            'upcoming' => StaffingRefusal::NotOpenYet,
            'closed' => StaffingRefusal::Closed,
            default => null,
        };
    }

    private function personRefusal(): ?StaffingRefusal
    {
        return match (true) {
            $this->viewer === null => StaffingRefusal::SignInNeeded,
            ! $this->isController() => StaffingRefusal::NotController,
            default => null,
        };
    }

    private function bookingMessage(StaffingRefusal $reason): string
    {
        return match ($reason) {
            StaffingRefusal::Draft => 'Controllers can book shifts once the event is published.',
            StaffingRefusal::OtherMode => 'This event does not use shift booking.',
            StaffingRefusal::Started => 'Booking closed when the event started.',
            StaffingRefusal::Cancelled => 'This date has been cancelled.',
            StaffingRefusal::NotNextDate => 'Shifts open for this date once the one before it is over.',
            StaffingRefusal::SignInNeeded => 'Sign in to book a shift.',
            StaffingRefusal::NotController => 'You need a controller rating (S1 or above) to book shifts.',
        };
    }

    private function interestMessage(StaffingRefusal $reason): string
    {
        $display = DisplayTime::for($this->viewer);

        return match ($reason) {
            StaffingRefusal::Draft => 'Controllers can show interest once the event is published.',
            StaffingRefusal::OtherMode => 'This event does not take staffing interest.',
            StaffingRefusal::Cancelled => 'This date has been cancelled.',
            StaffingRefusal::NotOpenYet => 'Controllers can show interest from '.$display->moment($this->occurrence->interestOpensAt()).'.',
            StaffingRefusal::Closed => 'Interest closed '.$display->moment($this->occurrence->interestClosesAt()).'.',
            StaffingRefusal::NotNextDate => 'Interest opens for this date once the one before it is over.',
            StaffingRefusal::SignInNeeded => 'Sign in to show your interest in controlling this event.',
            StaffingRefusal::NotController => 'You need a controller rating (S1 or above) to show interest.',
        };
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    private function ensure(?Refusal $refusal, string $field): void
    {
        if ($refusal === null) {
            return;
        }

        if ($refusal->reason->isAboutThePerson()) {
            throw new AuthorizationException($refusal->message);
        }

        throw ValidationException::withMessages([$field => $refusal->message]);
    }
}
