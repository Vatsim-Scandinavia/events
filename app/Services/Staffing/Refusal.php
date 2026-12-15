<?php

namespace App\Services\Staffing;

use App\Enums\StaffingRefusal;

/**
 * Why someone may not do something with staffing on a date, with the sentence that tells them.
 */
class Refusal
{
    public function __construct(
        public StaffingRefusal $reason,
        public string $message,
    ) {}

    /**
     * @return array{reason: string, message: string}
     */
    public function toArray(): array
    {
        return ['reason' => $this->reason->value, 'message' => $this->message];
    }
}
