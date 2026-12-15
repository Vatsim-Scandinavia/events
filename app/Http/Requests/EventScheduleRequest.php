<?php

namespace App\Http\Requests;

use App\Enums\RepeatInterval;
use App\Models\Event;
use App\Services\Staffing\EventSchedule;
use App\Services\Staffing\ScheduleInput;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * When an event takes place, as Users who can manage events set it on the create and edit pages.
 * The form also sends this on its own, to preview the dates before saving.
 */
class EventScheduleRequest extends FormRequest
{
    /**
     * Editing an event needs the right to manage events in the FIR that runs it now.
     */
    public function authorize(): bool
    {
        $event = $this->route('event');

        return $event instanceof Event ? Gate::allows('update', $event) : true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'starts_at' => ['required', 'date_format:Y-m-d H:i'],
            'ends_at' => ['required', 'date_format:Y-m-d H:i'],
            'timezone' => ['nullable', 'string', 'timezone:all'],
            'repeats' => ['required', Rule::enum(RepeatInterval::class)],
            'repeat_ends' => ['exclude_if:repeats,none', 'required', 'in:never,count,until'],
            'repeat_count' => ['exclude_if:repeats,none', 'exclude_unless:repeat_ends,count', 'required', 'integer', 'min:2', 'max:'.EventSchedule::MaxDates],
            'repeat_until' => ['exclude_if:repeats,none', 'exclude_unless:repeat_ends,until', 'required', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'starts_at.*' => 'Pick when the event starts.',
            'ends_at.*' => 'Pick when the event ends.',
            'repeat_count.*' => 'Repeat between 2 and '.EventSchedule::MaxDates.' times.',
            'repeat_until.*' => 'Pick the last date.',
            'timezone.*' => 'Pick a time zone from the list.',
        ];
    }

    /**
     * The schedule as entered, its times typed in the event's time zone (UTC unless staff
     * picked another).
     */
    public function scheduleInput(): ScheduleInput
    {
        $timezone = $this->validated('timezone') ?? 'UTC';
        $count = $this->validated('repeat_count');

        return new ScheduleInput(
            CarbonImmutable::parse($this->validated('starts_at'), $timezone)->utc(),
            CarbonImmutable::parse($this->validated('ends_at'), $timezone)->utc(),
            $timezone,
            RepeatInterval::from($this->validated('repeats')),
            // The form sends it as text when there's a banner with it.
            $count === null ? null : (int) $count,
            $this->validated('repeat_until'),
        );
    }
}
