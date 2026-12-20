<?php

namespace Tests\Concerns;

use App\Models\EventOccurrence;
use App\Models\EventPosition;
use App\Models\Shift;

/**
 * Lays out Open Booking Shifts straight in the database, for tests about what happens to them
 * once laid out. Tests about laying them out go through the staffing plan.
 */
trait LaysOutShifts
{
    /**
     * Adds a Shift Template to the position and copies it to every Occurrence of its Event, past
     * ones included, then returns its Shift on the first Occurrence.
     */
    protected function layShift(EventPosition $position, int $start, int $end): Shift
    {
        $template = $position->shiftTemplates()->create(['starts_offset' => $start, 'ends_offset' => $end]);

        foreach ($position->event->occurrences()->get() as $occurrence) {
            $occurrence->shifts()->create($template->shiftOn($occurrence));
        }

        return $template->shifts()->orderBy('starts_at')->firstOrFail();
    }

    /**
     * The Shift copied from the same Shift Template onto another Occurrence.
     */
    protected function shiftOn(Shift $shift, EventOccurrence $occurrence): Shift
    {
        return Shift::query()->where('shift_template_id', $shift->shift_template_id)->where('event_occurrence_id', $occurrence->id)->sole();
    }
}
