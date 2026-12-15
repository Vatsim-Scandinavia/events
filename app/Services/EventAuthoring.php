<?php

namespace App\Services;

use App\Models\Event;
use App\Services\Integrations\EventField;
use App\Services\Integrations\EventFields;
use App\Services\Integrations\Integrations;
use App\Services\Staffing\EventSchedule;
use App\Services\Staffing\Staffing;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Saves an event as staff entered it: its details, dates, banner and Integration fields, all
 * or nothing. New and existing events are saved the same way, so this is also what gives a
 * new event its Occurrences; creating the model alone gives it none.
 */
class EventAuthoring
{
    public function __construct(
        private EventSchedule $schedule,
        private Staffing $staffing,
        private EventBanners $banners,
        private Integrations $integrations,
    ) {}

    /**
     * @param  ?Event  $event  The event to change, or null to create one, as a Draft.
     *
     * @throws ValidationException when the schedule, the banner or an Integration field is
     *                             refused; nothing is saved then
     */
    public function save(?Event $event, EventInput $input): Event
    {
        // Planned against the dates the event has now, before its new details are written.
        $planned = $this->schedule->plan($event, $input->schedule);
        $previous = $event?->banner_path;
        $uploaded = $input->banner !== null ? $this->banners->store($input->banner) : null;
        $banner = $uploaded ?? ($input->removeBanner ? null : $previous);

        try {
            $saved = DB::transaction(function () use ($event, $input, $planned, $banner) {
                $event ??= new Event;
                $event->fill([...$input->details, ...$input->schedule->attributes(), 'banner_path' => $banner])->save();
                $this->staffing->reschedule($event, $planned);
                $this->saveIntegrationFields($event, $input);

                return $event;
            });
        } catch (Throwable $exception) {
            // The event still shows its previous banner, so only the new file goes.
            $this->banners->delete($uploaded);

            throw $exception;
        }

        if ($banner !== $previous) {
            $this->banners->delete($previous);
        }

        return $saved;
    }

    /**
     * The fields Integration features add to the event form.
     *
     * @param  ?Event  $event  The event being edited, whose values they show, or null for a new one.
     * @return Collection<int, EventField>
     */
    public function integrationFields(?Event $event): Collection
    {
        return collect($this->integrations->eventFields())
            ->flatMap(fn (EventFields $feature) => $feature->eventFields($event))
            ->values();
    }

    /**
     * Hands each Integration feature the values of its own fields.
     */
    private function saveIntegrationFields(Event $event, EventInput $input): void
    {
        $values = array_filter($input->integrationFields, fn (mixed $value) => filled($value));

        foreach ($this->integrations->eventFields() as $feature) {
            $keys = array_map(fn (EventField $field) => $field->key, $feature->eventFields($event));

            $feature->saveEventFields($event, Arr::only($values, $keys), array_values(array_intersect($input->removedIntegrationFields, $keys)));
        }
    }
}
