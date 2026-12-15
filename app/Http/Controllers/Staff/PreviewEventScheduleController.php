<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\EventScheduleRequest;
use App\Models\Event;
use App\Services\Staffing\EventSchedule;
use Illuminate\Http\JsonResponse;

/**
 * Previews the dates a schedule would give an event, for Users who can manage events, before it's
 * saved.
 */
class PreviewEventScheduleController extends Controller
{
    /**
     * The dates a schedule would give the event, so the form can say what saving will
     * move or delete. Nothing is saved; a schedule that can't be saved fails the same way.
     */
    public function __invoke(EventScheduleRequest $request, EventSchedule $schedule, ?Event $event = null): JsonResponse
    {
        $input = $request->scheduleInput();
        $planned = $schedule->plan($event, $input);

        return response()->json([
            'dates' => $planned->map(fn (array $date) => ['date' => $date['starts_at']->setTimezone($input->timezone)->toDateString(), 'id' => $date['id']])->values(),
            'removed' => $event ? $schedule->removed($event->occurrences()->get(), $planned)->pluck('id') : [],
        ]);
    }
}
