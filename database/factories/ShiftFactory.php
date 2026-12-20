<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\EventOccurrence;
use App\Models\EventPosition;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shift>
 */
class ShiftFactory extends Factory
{
    /**
     * An hour from the start of an Open Interest Event's Occurrence, on a new ATC Position, without
     * a Controller.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $occurrence = fn (array $attributes) => EventOccurrence::query()->findOrFail($attributes['event_occurrence_id']);

        return [
            'event_occurrence_id' => fn () => Event::factory()->withOpenInterest()->create()->occurrences()->value('id'),
            'event_position_id' => fn (array $attributes) => $occurrence($attributes)->event->positions()->create(['callsign' => 'EKCH_TWR'])->id,
            'shift_template_id' => null,
            'user_id' => null,
            'starts_at' => fn (array $attributes) => $occurrence($attributes)->starts_at,
            'ends_at' => fn (array $attributes) => $occurrence($attributes)->starts_at->addHour(),
        ];
    }

    /**
     * On the ATC Position, on one of its Event's Occurrences.
     */
    public function on(EventPosition $position, ?EventOccurrence $occurrence = null): static
    {
        return $this->state(fn () => [
            'event_position_id' => $position->id,
            'event_occurrence_id' => ($occurrence ?? $position->event->occurrences()->firstOrFail())->id,
        ]);
    }

    public function coveredBy(User $controller): static
    {
        return $this->state(['user_id' => $controller->id]);
    }
}
