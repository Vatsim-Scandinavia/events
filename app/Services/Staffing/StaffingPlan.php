<?php

namespace App\Services\Staffing;

use App\Enums\StaffingMode;
use App\Models\Event;
use App\Models\EventOccurrence;
use App\Models\Shift;
use App\Models\ShiftTemplate;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Saves what Users who can manage staffing planned on the staffing page in one go: the positions,
 * and either their Shift Templates (Open Booking) or the occurrence's Roster (Open Interest).
 * Nothing changes until they press save, so controllers never see (or book) a half-finished plan.
 *
 * The plan describes the full desired state. Its positions list holds positions and Sections
 * in the order shown, and that order is saved. Positions are identified by a key: the id of
 * an existing position, or a negative number for one added in this plan. Sections, Shift
 * Templates and the Roster's Shifts carry their id when they already exist; anything left out is
 * removed. Times are minutes from the start of the occurrence.
 *
 * Shift Templates are copied to every occurrence that hasn't started. Moving one there unbooks
 * its Shifts, and removing one removes them. Occurrences that have started keep theirs.
 */
class StaffingPlan
{
    /** As a pattern both PHP and JavaScript read the same way, without delimiters. */
    private const string Callsign = '^[A-Z0-9]+(_[A-Z0-9]+)+$';

    private const string Frequency = '^1[1-3]\d\.\d{2,3}$';

    /**
     * The rules for a position that the planner checks as staff type, so it can say what's
     * wrong before they save. Saving checks them again.
     *
     * @return array{callsign: array{pattern: string, message: string}, frequency: array{pattern: string, message: string}}
     */
    public static function positionRules(): array
    {
        return [
            'callsign' => ['pattern' => self::Callsign, 'message' => 'Use a callsign like EKCH_TWR.'],
            'frequency' => ['pattern' => self::Frequency, 'message' => 'Use a frequency like 118.105.'],
        ];
    }

    /**
     * Writes the plan without announcing it. Call it through Staffing::savePlan, which runs it
     * in a transaction, takes its turn with switching the staffing mode, and announces it.
     *
     * @param  Event  $event
     * @param  EventOccurrence  $occurrence
     * @param  array{
     *     positions: list<array{kind?: string, key?: int, callsign?: string, frequency?: string|null, id?: int|null, label?: string}>,
     *     shifts?: list<array{id?: int|null, position: int, start: int, end: int}>,
     *     roster?: list<array{id?: int|null, position: int, user_id: int, start: int, end: int}>,
     *     publish?: bool,
     * }  $plan
     * @return bool whether it saved the occurrence's roster, which only open-interest events have until they end
     *
     * @throws ValidationException when the plan breaks a staffing rule; nothing is saved
     */
    public function save(Event $event, EventOccurrence $occurrence, array $plan): bool
    {
        if ($event->staffing_mode === StaffingMode::None) {
            $this->fail('Choose how controllers staff this event before adding positions.');
        }

        $rows = $this->positionsAndSections($event, $plan['positions']);
        $callsigns = $rows->where('kind', 'position')->pluck('callsign', 'key');

        $shifts = $event->staffing_mode === StaffingMode::Shifts
            ? $this->shifts($event, $plan['shifts'] ?? [], $callsigns)
            : null;

        $editRoster = $event->staffing_mode === StaffingMode::OpenInterest && ! $occurrence->isRosterArchived();
        $roster = $editRoster ? $this->roster($occurrence, $plan['roster'] ?? [], $callsigns) : null;

        $ids = $this->savePositionsAndSections($event, $rows);

        if ($shifts !== null) {
            $this->saveShifts($event, $shifts, $ids);
        }

        if ($roster === null) {
            return false;
        }

        $this->saveRoster($occurrence, $roster, $ids);

        return true;
    }

    /**
     * @param  list<array{kind?: string, key?: int, callsign?: string, frequency?: string|null, id?: int|null, label?: string}>  $planned
     * @return Collection<int, array{kind: 'position', key: int, callsign: string, frequency: string|null}|array{kind: 'section', id: int|null, label: string}>
     */
    private function positionsAndSections(Event $event, array $planned): Collection
    {
        $existing = $event->positions()->pluck('id');
        $existingSections = $event->sections()->pluck('id');
        $seen = [];

        return collect($planned)->map(function (array $position) use ($existing, $existingSections, &$seen) {
            if (($position['kind'] ?? 'position') === 'section') {
                $id = $position['id'] ?? null;

                if ($id !== null && ! $existingSections->contains($id)) {
                    $this->fail('A section was removed by someone else. Reload the page and try again.');
                }

                return ['kind' => 'section', 'id' => $id, 'label' => trim($position['label'])];
            }

            $callsign = strtoupper(trim($position['callsign']));
            $frequency = filled($position['frequency'] ?? null) ? trim($position['frequency']) : null;

            if ($position['key'] > 0 && ! $existing->contains($position['key'])) {
                $this->fail("{$callsign} was removed by someone else. Reload the page and try again.");
            }

            if (! preg_match('/'.self::Callsign.'/', $callsign)) {
                $this->fail("“{$callsign}” isn't a callsign. Use one like EKCH_TWR.");
            }

            if ($frequency !== null && ! preg_match('/'.self::Frequency.'/', $frequency)) {
                $this->fail("Use a frequency like 118.105 for {$callsign}.");
            }

            if (isset($seen[$callsign])) {
                $this->fail("{$callsign} is listed twice.");
            }

            $seen[$callsign] = true;

            return ['kind' => 'position', 'key' => $position['key'], 'callsign' => $callsign, 'frequency' => $frequency];
        });
    }

    /**
     * @param  list<array{id?: int|null, position: int, start: int, end: int}>  $planned
     * @param  Collection<int, string>  $callsigns
     * @return list<array{id: int|null, position: int, start: int, end: int, moved: bool}>
     */
    private function shifts(Event $event, array $planned, Collection $callsigns): array
    {
        $existing = ShiftTemplate::query()
            ->whereIn('event_position_id', $event->positions()->select('id'))
            ->get()
            ->keyBy('id');
        $duration = $event->durationInMinutes();
        $shifts = [];

        foreach ($planned as $shift) {
            $id = $shift['id'] ?? null;
            $moved = false;
            $callsign = $callsigns[$shift['position']] ?? $this->fail('A shift belongs to a position that is no longer in the plan.');
            $this->ensureWithin($shift['start'], $shift['end'], $duration, "A shift on {$callsign}");

            if ($id !== null) {
                $current = $existing[$id] ?? $this->fail("A shift on {$callsign} was removed by someone else. Reload the page and try again.");
                $moved = $current->event_position_id !== $shift['position']
                    || $current->starts_offset !== $shift['start']
                    || $current->ends_offset !== $shift['end'];
            }

            $shifts[] = ['id' => $id, 'position' => $shift['position'], 'start' => $shift['start'], 'end' => $shift['end'], 'moved' => $moved];
        }

        $this->ensureNoOverlap($shifts, 'position', fn (array $a) => "Two shifts on {$callsigns[$a['position']]} overlap.");

        return $shifts;
    }

    /**
     * @param  list<array{id?: int|null, position: int, user_id: int, start: int, end: int}>  $planned
     * @param  Collection<int, string>  $callsigns
     * @return list<array{id: int|null, position: int, user_id: int, start: int, end: int}>
     */
    private function roster(EventOccurrence $occurrence, array $planned, Collection $callsigns): array
    {
        $existing = $occurrence->shifts()->whereNull('shift_template_id')->pluck('id');
        $users = User::query()->whereKey(array_column($planned, 'user_id'))->get()->keyBy('id');
        $duration = (int) $occurrence->starts_at->diffInMinutes($occurrence->ends_at);
        $entries = [];

        foreach ($planned as $entry) {
            $id = $entry['id'] ?? null;
            $callsign = $callsigns[$entry['position']] ?? $this->fail('A shift belongs to a position that is no longer in the plan.');
            $user = $users[$entry['user_id']] ?? $this->fail("A controller rostered on {$callsign} no longer exists.");

            if (! $user->can('staff', $occurrence->event)) {
                $this->fail("{$user->displayNameWithCid()} isn't a rated controller.");
            }

            if ($id !== null && ! $existing->contains($id)) {
                $this->fail("{$user->displayNameWithCid()}'s shift was removed by someone else. Reload the page and try again.");
            }

            $this->ensureWithin($entry['start'], $entry['end'], $duration, "{$user->displayNameWithCid()}'s shift on {$callsign}");

            $entries[] = ['id' => $id, 'position' => $entry['position'], 'user_id' => $user->id, 'start' => $entry['start'], 'end' => $entry['end']];
        }

        $this->ensureNoOverlap($entries, 'position', fn (array $a, array $b) => "{$users[$a['user_id']]->displayNameWithCid()} and {$users[$b['user_id']]->displayNameWithCid()} overlap on {$callsigns[$a['position']]}.");
        $this->ensureNoOverlap($entries, 'user_id', fn (array $a, array $b) => "{$users[$a['user_id']]->displayNameWithCid()} is rostered on {$callsigns[$a['position']]} and {$callsigns[$b['position']]} at the same time.");

        return $entries;
    }

    /**
     * Saves the positions and Sections, numbered in the order they were planned.
     *
     * @param  Collection<int, array{kind: 'position', key: int, callsign: string, frequency: string|null}|array{kind: 'section', id: int|null, label: string}>  $rows
     * @return array<int, int> position ids by plan key
     */
    private function savePositionsAndSections(Event $event, Collection $rows): array
    {
        $positions = $rows->where('kind', 'position');
        $sections = $rows->where('kind', 'section');

        // Removing a position takes its Shift Templates, Shifts and interest picks with it, on every date.
        $event->positions()->whereNotIn('id', $positions->pluck('key')->filter(fn (int $key) => $key > 0))->delete();
        $event->sections()->whereNotIn('id', $sections->pluck('id')->filter())->delete();

        foreach ($sections as $sort => $section) {
            $attributes = ['label' => $section['label'], 'sort' => $sort];

            $section['id'] !== null
                ? $event->sections()->findOrFail($section['id'])->update($attributes)
                : $event->sections()->create($attributes);
        }

        $ids = [];

        foreach ($positions as $sort => $position) {
            $attributes = ['callsign' => $position['callsign'], 'frequency' => $position['frequency'], 'sort' => $sort];

            $ids[$position['key']] = $position['key'] > 0
                ? tap($event->positions()->findOrFail($position['key']))->update($attributes)->id
                : $event->positions()->create($attributes)->id;
        }

        return $ids;
    }

    /**
     * Saves the Shift Templates and copies them to every occurrence that hasn't started.
     *
     * @param  list<array{id: int|null, position: int, start: int, end: int, moved: bool}>  $shifts
     * @param  array<int, int>  $ids
     */
    private function saveShifts(Event $event, array $shifts, array $ids): void
    {
        $templates = ShiftTemplate::query()->whereIn('event_position_id', $event->positions()->select('id'));
        $upcoming = $event->occurrences()->where('starts_at', '>', now())->get();
        $removed = (clone $templates)->whereNotIn('id', array_filter(array_column($shifts, 'id')))->pluck('id');

        Shift::query()->whereIn('shift_template_id', $removed)->whereIn('event_occurrence_id', $upcoming->pluck('id'))->delete();
        ShiftTemplate::query()->whereKey($removed)->delete();

        $copies = Shift::query()
            ->whereIn('event_occurrence_id', $upcoming->pluck('id'))
            ->whereNotNull('shift_template_id')
            ->get()
            ->keyBy(fn (Shift $copy) => "{$copy->shift_template_id}:{$copy->event_occurrence_id}");

        foreach ($shifts as $shift) {
            $attributes = ['event_position_id' => $ids[$shift['position']], 'starts_offset' => $shift['start'], 'ends_offset' => $shift['end']];

            $template = $shift['id']
                ? tap((clone $templates)->findOrFail($shift['id']))->update($attributes)
                : ShiftTemplate::create($attributes);

            foreach ($upcoming as $occurrence) {
                $copy = $copies->get("{$template->id}:{$occurrence->id}");

                if ($copy === null) {
                    $occurrence->shifts()->create($template->shiftOn($occurrence));

                    continue;
                }

                // Moving a booked Shift releases it: the controller is no longer booked.
                if ($shift['moved']) {
                    $copy->update($template->shiftOn($occurrence));
                }
            }
        }
    }

    /**
     * @param  list<array{id: int|null, position: int, user_id: int, start: int, end: int}>  $entries
     * @param  array<int, int>  $ids
     */
    private function saveRoster(EventOccurrence $occurrence, array $entries, array $ids): void
    {
        $roster = fn () => $occurrence->shifts()->whereNull('shift_template_id');

        $roster()->whereNotIn('id', array_filter(array_column($entries, 'id')))->delete();

        foreach ($entries as $entry) {
            $attributes = [
                'event_position_id' => $ids[$entry['position']],
                'user_id' => $entry['user_id'],
                'starts_at' => $occurrence->starts_at->addMinutes($entry['start']),
                'ends_at' => $occurrence->starts_at->addMinutes($entry['end']),
            ];

            $entry['id']
                ? $roster()->whereKey($entry['id'])->update($attributes)
                : $occurrence->shifts()->create($attributes);
        }
    }

    private function ensureWithin(int $start, int $end, int $duration, string $what): void
    {
        if ($start < 0 || $end > $duration || $end <= $start) {
            $this->fail("{$what} falls outside the event.");
        }
    }

    /**
     * @param  list<array<string, mixed>>  $spans
     * @param  callable(array<string, mixed>, array<string, mixed>): string  $message
     */
    private function ensureNoOverlap(array $spans, string $groupBy, callable $message): void
    {
        foreach (collect($spans)->groupBy($groupBy) as $group) {
            $sorted = $group->sortBy('start')->values();

            for ($i = 1; $i < $sorted->count(); $i++) {
                if ($sorted[$i]['start'] < $sorted[$i - 1]['end']) {
                    $this->fail($message($sorted[$i - 1], $sorted[$i]));
                }
            }
        }
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['plan' => $message]);
    }
}
