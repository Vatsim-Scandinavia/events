// Mirrors App\Services\Staffing\StaffingPresenter. from/until are HH:MM in UTC, for editing;
// date, time and the *At labels are preformatted in the viewer's time zone.
import type { StaffingMode, StaffingRefusal } from '@/types/enums';

export type { StaffingMode };

export type Controller = {
    id: number;
    name: string;
    cid: number | null;
    // Whether the CID goes beside the name; not when the name shown is the CID.
    showCid: boolean;
    rating: string | null;
};

export type Occurrence = {
    id: number;
    date: string;
    time: string;
    hasStarted: boolean;
    hasEnded: boolean;
    // Cancelled on its own or with the whole event.
    cancelled: boolean;
};

// A labelled break in an Event's list of positions, grouping the positions below it.
export type PositionSection = {
    id: number;
    label: string;
};

export type StaffingPosition = {
    id: number;
    callsign: string;
    frequency: string | null;
    // Shared with Sections, which interleave with positions in the order staff set.
    sort: number;
    // The Section it falls under; null above the first one.
    section: PositionSection | null;
    // What the signed-in controller should know before working it, e.g. a missing endorsement.
    note: string | null;
};

// A known position from the ATC Position Catalogue, suggested when staff add a position.
export type CatalogueAtcPosition = {
    callsign: string;
    name: string | null;
    frequency: string | null;
};

// A Shift on one date; its id is the one to book or cancel.
export type Shift = {
    id: number;
    // e.g. "16:00–18:00z" or "18:00–20:00 CEST".
    time: string;
    // Minutes from the start of the date.
    startOffset: number;
    endOffset: number;
    booking: {
        controller: Controller;
        isMine: boolean;
        canCancel: boolean;
        // From Integrations, for staff and the controller booked; never a blocker.
        notes: string[];
    } | null;
};

export type PositionWithShifts = StaffingPosition & {
    shifts: Shift[];
};

// A Shift Template on the planner, with who booked its Shift on the date shown. Its id is the
// Shift Template's, the same on every date.
export type ShiftTemplate = Shift & {
    // Bookings of its Shifts on dates that haven't started, which moving or removing it unbooks.
    upcomingBookings: number;
};

export type PositionWithShiftTemplates = StaffingPosition & {
    shifts: ShiftTemplate[];
};

export type Availability = {
    from: string;
    until: string;
    time: string;
    // Minutes from the start of the occurrence.
    fromOffset: number;
    untilOffset: number;
};

export type Interest = {
    id: number;
    positionIds: number[];
    callsigns: string[];
    // In time order, never overlapping.
    availabilities: Availability[];
    notes: string | null;
};

export type RosterShift = {
    id: number;
    positionId: number;
    callsign: string;
    section: PositionSection | null;
    controller: Controller;
    time: string;
    // Minutes from the start of the occurrence.
    startOffset: number;
    endOffset: number;
    // From Integrations, for staff and the controller rostered; never a blocker.
    notes: string[];
};

export type InterestPeriodState = 'upcoming' | 'open' | 'closed';

// Why the viewer can't book or show interest on the date, as App\Services\Staffing\Refusal sends
// it: the reason, with the sentence that tells them. Null when they can.
export type Refusal = { reason: StaffingRefusal; message: string };

type StaffingBase = {
    // Controllers can't book or show interest until the event is published.
    draft: boolean;
    canManage: boolean;
    viewer: { signedIn: boolean; eligible: boolean };
    occurrence: Occurrence;
    occurrences: Occurrence[];
};

export type EventStaffing =
    | (StaffingBase & { mode: 'none' })
    | (StaffingBase & { mode: 'shifts'; booking: { refusal: Refusal | null }; positions: PositionWithShifts[] })
    | (StaffingBase & {
          mode: 'open_interest';
          positions: StaffingPosition[];
          // `all` is everyone's interest, sent only to Users who can view or manage the event's staffing.
          interest: {
              state: InterestPeriodState;
              refusal: Refusal | null;
              opensAt: string;
              closesAt: string;
              mine: Interest | null;
              all: StaffInterest[] | null;
          };
          rosterPublished: boolean;
          roster: RosterShift[] | null;
      });

// The staff page's props, from StaffingPresenter::forStaff().
export type StaffOccurrence = Occurrence & {
    interestState: InterestPeriodState;
    interestOpensAt: string;
    rosterPublished: boolean;
    rosterArchived: boolean;
    // The event is still a Draft, so its roster can't be published yet.
    eventDraft: boolean;
    startsAt: string;
    // What follows a time to name the viewer's zone, as DisplayTime writes it: "z" or " CEST".
    zone: string;
    durationMinutes: number;
};

export type StaffInterest = Interest & { controller: Controller };
