<?php

namespace App\Services;

use App\Services\Staffing\ScheduleInput;
use Illuminate\Http\UploadedFile;

/**
 * Everything staff enter about an event, already validated, for EventAuthoring to save.
 */
class EventInput
{
    /**
     * @param  array<string, mixed>  $details  The event's own attributes, other than its schedule and banner.
     * @param  ?UploadedFile  $banner  A new banner, or null to keep the one it has.
     * @param  array<string, string|null>  $integrationFields  Values for Integration fields, by key. An empty one keeps what it was.
     * @param  list<string>  $removedIntegrationFields  Keys of the Integration fields staff cleared.
     */
    public function __construct(
        public array $details,
        public ScheduleInput $schedule,
        public ?UploadedFile $banner = null,
        public bool $removeBanner = false,
        public array $integrationFields = [],
        public array $removedIntegrationFields = [],
    ) {}
}
