<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\EventScheduleRequest;
use App\Models\Event;
use App\Services\Staffing\EventSchedule;
use Illuminate\Http\JsonResponse;

/**
 * Event Staff previewing the dates a schedule would give an event, before saving it.
 */
class PreviewEventScheduleController extends Controller
{
    /**
     * The dates a schedule would give the event, so the form can say what saving will
     * move or delete. Nothing is saved; a schedule that can't be saved fails the same way.
     */
    public function __invoke(EventScheduleRequest $request, EventSchedule $schedule, ?Event $event = null): JsonResponse
    {
        $planned = $request->plan($schedule, $event);
        $timezone = $request->firstSpan()['timezone'];

        return response()->json([
            'dates' => $planned->map(fn (array $date) => ['date' => $date['starts_at']->setTimezone($timezone)->toDateString(), 'id' => $date['id']])->values(),
            'removed' => $event ? $schedule->removed($event->occurrences()->get(), $planned)->pluck('id') : [],
        ]);
    }
}
