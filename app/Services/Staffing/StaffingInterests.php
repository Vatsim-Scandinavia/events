<?php

namespace App\Services\Staffing;

use App\Models\EventOccurrence;
use App\Models\StaffingInterest;
use App\Models\User;
use App\Services\DisplayTime;
use App\Services\ZuluTime;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Controllers showing interest in staffing an open-interest event.
 */
class StaffingInterests
{
    /**
     * Create or replace the user's interest in the occurrence.
     *
     * @param  list<int>  $positionIds
     * @param  list<array{from: string, until: string}>  $availabilities  HH:MM in the user's time zone; none means the whole event
     *
     * @throws AuthorizationException when the user isn't an eligible controller
     * @throws ValidationException when the Interest Period is closed or the details are invalid
     */
    public function submit(User $user, EventOccurrence $occurrence, array $positionIds, array $availabilities, ?string $notes): StaffingInterest
    {
        StaffingEligibility::for($occurrence, $user)->ensureCanShowInterest();

        $validPositions = $occurrence->event->positions()->whereKey($positionIds)->pluck('id');

        if ($validPositions->isEmpty() || $validPositions->count() !== count(array_unique($positionIds))) {
            throw ValidationException::withMessages(['positions' => 'Pick one or more of the positions for this event.']);
        }

        $spans = $this->resolveAvailabilities($occurrence, $availabilities, DisplayTime::for($user));

        return DB::transaction(function () use ($user, $occurrence, $validPositions, $spans, $notes) {
            $interest = $occurrence->interests()->updateOrCreate(['user_id' => $user->id], ['notes' => $notes]);

            $interest->positions()->sync($validPositions);
            $interest->availabilities()->delete();
            $interest->availabilities()->createMany($spans);

            return $interest;
        });
    }

    /**
     * Read each HH:MM availability in the user's time zone against the occurrence, which must contain
     * them all without overlaps. None means available for the whole event.
     *
     * @param  list<array{from: string, until: string}>  $availabilities
     * @return list<array{starts_at: CarbonImmutable, ends_at: CarbonImmutable}>
     *
     * @throws ValidationException
     */
    private function resolveAvailabilities(EventOccurrence $occurrence, array $availabilities, DisplayTime $display): array
    {
        if ($availabilities === []) {
            return [['starts_at' => $occurrence->starts_at, 'ends_at' => $occurrence->ends_at]];
        }

        $spans = [];

        foreach ($availabilities as $index => $availability) {
            $startsAt = ZuluTime::at($occurrence->starts_at, $availability['from'], $display->timezone);
            $endsAt = ZuluTime::endAfter($startsAt, $availability['until'], $display->timezone);

            if ($endsAt->greaterThan($occurrence->ends_at)) {
                throw ValidationException::withMessages([
                    "availabilities.{$index}" => "Your availability must fall within the event ({$display->range($occurrence->starts_at, $occurrence->ends_at)}).",
                ]);
            }

            $spans[$index] = ['starts_at' => $startsAt, 'ends_at' => $endsAt];
        }

        uasort($spans, fn (array $a, array $b) => $a['starts_at'] <=> $b['starts_at']);

        $previous = null;

        foreach ($spans as $index => $span) {
            if ($previous && $span['starts_at']->lessThan($previous['ends_at'])) {
                throw ValidationException::withMessages(["availabilities.{$index}" => 'This overlaps your other availability.']);
            }

            $previous = $span;
        }

        return array_values($spans);
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function withdraw(User $user, EventOccurrence $occurrence): void
    {
        StaffingEligibility::for($occurrence, $user)->ensureCanWithdrawInterest();

        $occurrence->interests()->where('user_id', $user->id)->delete();
    }
}
