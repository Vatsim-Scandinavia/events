<?php

namespace App\Http\Resources\Api\V1;

use App\Models\EventOccurrence;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * A date on its own, with how it's staffed and a summary of its event.
 *
 * @mixin EventOccurrence
 */
#[SchemaName('OccurrenceDetailResource')]
class OccurrenceDetailsResource extends OccurrencesResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            /** Whether controllers staff this date through shifts or a roster. */
            'staffingMode' => $this->event->staffing_mode,
            'event' => new EventsResource($this->event),
        ];
    }
}
