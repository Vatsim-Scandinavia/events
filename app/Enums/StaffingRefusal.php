<?php

namespace App\Enums;

/**
 * Why someone can't book a shift, show Staffing Interest or withdraw it on a date right now.
 * Reasons about the date come before reasons about the person (see StaffingEligibility).
 */
enum StaffingRefusal: string
{
    /** The Event isn't published yet. */
    case Draft = 'draft';

    /** The Event isn't staffed the way that was asked for: through shifts, or through Staffing Interest. */
    case OtherMode = 'other_mode';

    /** Booking closed when the date started. */
    case Started = 'started';

    /** The date, or the whole Event, has been cancelled. */
    case Cancelled = 'cancelled';

    /** The window for showing interest hasn't opened yet. */
    case NotOpenYet = 'not_open_yet';

    /** The window for showing interest has closed. */
    case Closed = 'closed';

    /** Controllers only staff the Event's next date for now. */
    case NotNextDate = 'not_next_date';

    /** Nobody's signed in. */
    case SignInNeeded = 'sign_in_needed';

    /** The person may not control on this Event: they have no Controller Access, Hub-wide or in its FIR. */
    case NotController = 'not_controller';

    /**
     * Whether the refusal is about who is asking rather than the date, so it is an authorization failure.
     */
    public function isAboutThePerson(): bool
    {
        return $this === self::SignInNeeded || $this === self::NotController;
    }
}
