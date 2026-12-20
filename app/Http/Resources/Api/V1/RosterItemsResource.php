<?php

namespace App\Http\Resources\Api\V1;

use App\Services\Staffing\RosterItem;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A Shift: a position worked for a span of one date, booked or open.
 *
 * @property RosterItem $resource
 */
#[SchemaName('RosterItemResource')]
class RosterItemsResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** `shift` for one laid out for controllers to book, `rosterEntry` for one staff assigned. */
            'kind' => $this->resource->hasTemplate() ? 'shift' : 'rosterEntry',
            /**
             * For `shift`, the id of the shift as the event's positions list it, the same on every
             * date. For `rosterEntry`, the id of this one.
             *
             * @var int
             */
            'id' => $this->resource->shift->shift_template_id ?? $this->resource->shift->id,
            'position' => [
                'id' => $this->resource->position->id,
                'callsign' => $this->resource->position->callsign,
                'frequency' => $this->resource->position->frequency,
            ],
            'startsAt' => $this->resource->startsAt->utc()->toIso8601String(),
            'endsAt' => $this->resource->endsAt->utc()->toIso8601String(),
            /** Who works it, or null while a shift is open. */
            'controller' => $this->resource->controller() !== null ? new ControllersResource($this->resource->controller()) : null,
        ];
    }
}
