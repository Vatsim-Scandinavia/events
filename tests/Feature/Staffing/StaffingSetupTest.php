<?php

namespace Tests\Feature\Staffing;

use App\Enums\StaffingMode;
use App\Models\Event;
use App\Models\EventOccurrence;
use App\Models\EventSection;
use App\Models\Shift;
use App\Models\ShiftTemplate;
use App\Models\User;
use App\Services\Staffing\Staffing;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\LaysOutShifts;
use Tests\TestCase;

class StaffingSetupTest extends TestCase
{
    use LaysOutShifts;
    use RefreshDatabase;

    private Event $event;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-01 12:00', 'UTC'));

        // 22:00z on 10 November until 02:00z the next day.
        $this->event = Event::factory()->create([
            'starts_at' => Carbon::parse('2026-11-10 22:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-11-11 02:00', 'UTC'),
        ]);
        $this->staff = User::factory()->staff()->create();
    }

    public function test_the_planner_names_the_viewers_zone_as_the_rest_of_the_hub_does(): void
    {
        $this->actingAs(User::factory()->staff()->withTimezone('Asia/Tokyo')->create())
            ->get("/events/{$this->event->getRouteKey()}/staffing")
            ->assertInertia(fn (Assert $page) => $page->where('occurrence.zone', ' JST'));
    }

    public function test_every_event_gets_an_occurrence_on_its_own_dates(): void
    {
        $occurrence = $this->event->occurrences()->sole();

        $this->assertTrue($occurrence->starts_at->eq($this->event->starts_at));
        $this->assertTrue($occurrence->ends_at->eq($this->event->ends_at));
    }

    public function test_staff_can_choose_the_staffing_mode_and_interest_period(): void
    {
        $this->actingAs($this->staff)->put("/events/{$this->event->getRouteKey()}/staffing", [
            'mode' => 'open_interest',
            'interest_opens_hours' => 240,
            'interest_closes_hours' => 24,
        ])->assertSessionHasNoErrors();

        $this->event->refresh();
        $this->assertSame(StaffingMode::OpenInterest, $this->event->staffing_mode);
        $this->assertSame(240, $this->event->interest_opens_hours);
        $this->assertSame(24, $this->event->interest_closes_hours);
    }

    public function test_the_interest_period_must_close_after_it_opens(): void
    {
        $this->actingAs($this->staff)->put("/events/{$this->event->getRouteKey()}/staffing", [
            'mode' => 'open_interest',
            'interest_opens_hours' => 24,
            'interest_closes_hours' => 48,
        ])->assertSessionHasErrors('interest_closes_hours');
    }

    /**
     * The event's first date, the one a week later, and one under way since an hour ago.
     *
     * @return array{0: EventOccurrence, 1: EventOccurrence, 2: EventOccurrence}
     */
    private function repeatingDates(): array
    {
        $first = $this->event->occurrences()->sole();
        $next = $this->event->occurrences()->create(['starts_at' => $first->starts_at->addWeek(), 'ends_at' => $first->ends_at->addWeek()]);
        $underWay = $this->event->occurrences()->create(['starts_at' => now()->subHour(), 'ends_at' => now()->addHours(3)]);

        return [$first, $next, $underWay];
    }

    /**
     * Save the staffing plan as the staff page does.
     *
     * @param  array<string, mixed>  $plan
     */
    private function savePlan(array $plan, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->staff)->put("/events/{$this->event->getRouteKey()}/staffing/plan", [
            'occurrence_id' => $this->event->occurrences()->orderBy('id')->firstOrFail()->id,
            ...$plan,
        ]);
    }

    private function switchMode(string $mode)
    {
        return $this->actingAs($this->staff)->put("/events/{$this->event->getRouteKey()}/staffing", [
            'mode' => $mode,
            'interest_opens_hours' => 336,
            'interest_closes_hours' => 48,
        ]);
    }

    public function test_switching_away_from_shifts_clears_shifts_and_bookings_but_keeps_positions(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);
        $tower = $this->event->positions()->create(['callsign' => 'EKCH_TWR']);
        $past = $this->event->occurrences()->create(['starts_at' => now()->subWeek(), 'ends_at' => now()->subWeek()->addHours(4)]);
        $shift = $this->layShift($tower, 0, 120);
        $shift = $this->shiftOn($shift, $this->event->occurrences()->whereKeyNot($past->id)->sole());
        $shift->update(['user_id' => User::factory()->controller()->create()->id]);
        $pastShift = tap($this->shiftOn($shift, $past))->update(['user_id' => User::factory()->controller()->create()->id]);

        // Saving the same mode again changes nothing.
        $this->switchMode('shifts')->assertSessionHasNoErrors();
        $this->assertNotNull($shift->fresh()->user_id);

        $this->switchMode('open_interest')->assertSessionHasNoErrors();
        $this->assertModelMissing($shift);
        $this->assertSoftDeleted($shift->template);
        $this->assertModelExists($tower);

        // A past date's bookings are kept as a record.
        $this->assertNotNull($pastShift->fresh()->user_id);

        // Switching back doesn't bring them back.
        $this->switchMode('shifts');
        $this->assertSame(0, $tower->shiftTemplates()->count());
    }

    public function test_switching_away_from_open_interest_clears_interest_and_the_roster(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::OpenInterest]);
        $tower = $this->event->positions()->create(['callsign' => 'EKCH_TWR']);
        $occurrence = $this->event->occurrences()->sole();
        $controller = User::factory()->controller()->create();
        $interest = $occurrence->interests()->create(['user_id' => $controller->id]);
        $interest->availabilities()->create(['starts_at' => $occurrence->starts_at, 'ends_at' => $occurrence->ends_at]);
        $entry = $occurrence->shifts()->create(['event_position_id' => $tower->id, 'user_id' => $controller->id, 'starts_at' => $occurrence->starts_at, 'ends_at' => $occurrence->ends_at]);
        $occurrence->update(['roster_published_at' => now()]);

        // A past date's roster is kept as a record.
        $past = $this->event->occurrences()->create(['starts_at' => now()->subWeek(), 'ends_at' => now()->subWeek()->addHours(4), 'roster_published_at' => now()->subWeek()]);
        $archived = $past->shifts()->create(['event_position_id' => $tower->id, 'user_id' => $controller->id, 'starts_at' => $past->starts_at, 'ends_at' => $past->ends_at]);

        $this->switchMode('shifts')->assertSessionHasNoErrors();

        $this->assertModelMissing($interest);
        $this->assertModelMissing($entry);
        $this->assertNull($occurrence->fresh()->roster_published_at);
        $this->assertModelExists($archived);
        $this->assertModelExists($tower);
    }

    public function test_switching_staffing_off_removes_the_positions_too(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);
        $tower = $this->event->positions()->create(['callsign' => 'EKCH_TWR']);
        $this->layShift($tower, 0, 120);

        $section = EventSection::factory()->for($this->event)->create();

        $this->switchMode('none')->assertSessionHasNoErrors();

        $this->assertModelMissing($tower);
        $this->assertModelMissing($section);
        $this->assertSame(StaffingMode::None, $this->event->fresh()->staffing_mode);
    }

    public function test_positions_cannot_be_planned_without_a_staffing_mode(): void
    {
        $this->savePlan(['positions' => [['key' => -1, 'callsign' => 'EKCH_TWR']]])->assertSessionHasErrors('plan');

        $this->assertSame(0, $this->event->positions()->count());
    }

    public function test_positions_and_their_shifts_are_saved_together(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);

        $this->savePlan([
            'positions' => [['key' => -1, 'callsign' => 'ekch_twr', 'frequency' => '118.105'], ['key' => -2, 'callsign' => 'EKCH_APP']],
            'shifts' => [
                ['position' => -1, 'start' => 0, 'end' => 120],
                ['position' => -1, 'start' => 120, 'end' => 240],
                ['position' => -2, 'start' => 0, 'end' => 120],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(['EKCH_TWR', 'EKCH_APP'], $this->event->positions()->pluck('callsign')->all());
        $tower = $this->event->positions()->firstWhere('callsign', 'EKCH_TWR');
        $this->assertSame([[0, 120], [120, 240]], $tower->shiftTemplates->map(fn ($shift) => [$shift->starts_offset, $shift->ends_offset])->all());
        $this->assertSame('118.105', $tower->frequency);
        $this->assertSame(3, $this->event->occurrences()->sole()->shifts()->count());
    }

    public function test_positions_are_reordered_in_place_keeping_their_shifts(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);
        $tower = $this->event->positions()->create(['callsign' => 'EKCH_TWR', 'sort' => 0]);
        $approach = $this->event->positions()->create(['callsign' => 'EKCH_APP', 'sort' => 1]);
        $shift = $this->layShift($tower, 0, 120)->template;

        $this->savePlan([
            'positions' => [['key' => $approach->id, 'callsign' => 'EKCH_APP'], ['key' => $tower->id, 'callsign' => 'EKCH_TWR']],
            'shifts' => [['id' => $shift->id, 'position' => $tower->id, 'start' => 0, 'end' => 120]],
        ])->assertSessionHasNoErrors();

        $this->assertSame([$approach->id, $tower->id], $this->event->positions()->pluck('id')->all());
        $this->assertModelExists($shift);
    }

    public function test_sections_are_saved_between_positions_in_the_order_planned(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);

        $this->savePlan(['positions' => [
            ['kind' => 'section', 'id' => null, 'label' => '  Kastrup  '],
            ['kind' => 'position', 'key' => -1, 'callsign' => 'EKCH_TWR'],
            ['kind' => 'section', 'id' => null, 'label' => 'Approach'],
            ['kind' => 'position', 'key' => -2, 'callsign' => 'EKCH_APP'],
        ]])->assertSessionHasNoErrors();

        [$kastrup, $approach] = $this->event->sections()->get()->all();
        $this->assertSame(['Kastrup', 'Approach'], [$kastrup->label, $approach->label]);
        $sections = $this->event->sectionsFor($positions = $this->event->positions()->get());
        $this->assertSame([$kastrup->id, $approach->id], $positions->map(fn ($position) => $sections[$position->id]->id)->all());

        // Renaming one Section and leaving the other out keeps the positions.
        $this->savePlan(['positions' => [
            ['kind' => 'section', 'id' => $kastrup->id, 'label' => 'Copenhagen'],
            ['kind' => 'position', 'key' => $positions[0]->id, 'callsign' => 'EKCH_TWR'],
            ['kind' => 'position', 'key' => $positions[1]->id, 'callsign' => 'EKCH_APP'],
        ]])->assertSessionHasNoErrors();

        $this->assertSame('Copenhagen', $kastrup->fresh()->label);
        $this->assertModelMissing($approach);
        $this->assertSame(2, $this->event->positions()->count());
    }

    public function test_a_plan_checked_against_a_staffing_mode_that_has_since_changed_is_refused(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);
        $checkedAgainst = $this->event->fresh();
        $this->switchMode('none')->assertSessionHasNoErrors();

        try {
            app(Staffing::class)->savePlan($checkedAgainst, $this->event->occurrences()->sole(), [
                'positions' => [['kind' => 'section', 'id' => null, 'label' => 'Kastrup'], ['key' => -1, 'callsign' => 'EKCH_TWR']],
            ]);
            $this->fail('The plan was saved.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('just changed', $exception->errors()['plan'][0]);
        }

        $this->assertSame(0, $this->event->positions()->count());
        $this->assertSame(0, $this->event->sections()->count());
    }

    public function test_section_labels_are_required_and_kept_short_and_sections_of_other_events_are_refused(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);

        foreach ([null, '', '   '] as $label) {
            $this->savePlan(['positions' => [['kind' => 'section', 'label' => $label]]])
                ->assertSessionHasErrors(['positions.0.label' => 'One or more sections haven’t been named.']);
        }
        $this->savePlan(['positions' => [['kind' => 'section']]])
            ->assertSessionHasErrors(['positions.0.label' => 'One or more sections haven’t been named.']);

        $this->savePlan(['positions' => [['kind' => 'section', 'label' => str_repeat('a', 41)]]])
            ->assertSessionHasErrors(['positions.0.label' => 'Keep section names to 40 characters.']);
        $this->savePlan(['positions' => [['kind' => 'section', 'id' => EventSection::factory()->create()->id, 'label' => 'Kastrup']]])
            ->assertSessionHasErrors('plan');

        $this->assertSame(0, $this->event->sections()->count());
    }

    public function test_upgrading_names_the_sections_saved_without_one(): void
    {
        $migration = require database_path('migrations/2026_12_12_142604_require_event_section_labels.php');
        $migration->down();
        $unnamed = EventSection::factory()->for($this->event)->create(['label' => null]);
        $kastrup = EventSection::factory()->for($this->event)->create(['label' => 'Kastrup']);

        $migration->up();

        $this->assertSame(['Section', 'Kastrup'], [$unnamed->fresh()->label, $kastrup->fresh()->label]);
        $this->expectException(QueryException::class);
        EventSection::factory()->for($this->event)->create(['label' => null]);
    }

    public function test_the_event_page_shows_each_position_under_its_section_and_the_roster_in_position_order(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::OpenInterest]);
        $section = EventSection::factory()->for($this->event)->create(['label' => 'Approach', 'sort' => 1]);
        $tower = $this->event->positions()->create(['callsign' => 'EKCH_TWR', 'sort' => 0]);
        $approach = $this->event->positions()->create(['callsign' => 'EKCH_APP', 'sort' => 2]);
        $occurrence = $this->event->occurrences()->sole();
        $occurrence->update(['roster_published_at' => now()]);
        // The approach entry starts first, but the tower comes first in the order staff set.
        $occurrence->shifts()->create(['event_position_id' => $approach->id, 'user_id' => User::factory()->controller()->create()->id, 'starts_at' => $occurrence->starts_at, 'ends_at' => $occurrence->ends_at]);
        $occurrence->shifts()->create(['event_position_id' => $tower->id, 'user_id' => User::factory()->controller()->create()->id, 'starts_at' => $occurrence->starts_at->addHour(), 'ends_at' => $occurrence->ends_at]);

        $this->actingAsGuest();
        $this->get("/events/{$this->event->getRouteKey()}")->assertInertia(fn (Assert $page) => $page
            ->where('staffing.positions.0.section', null)
            ->where('staffing.positions.1.section', ['id' => $section->id, 'label' => 'Approach'])
            ->where('staffing.roster.0.callsign', 'EKCH_TWR')
            ->where('staffing.roster.1.section.label', 'Approach'));
    }

    public function test_nothing_is_saved_when_any_part_of_the_plan_breaks_a_rule(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);
        $tower = $this->event->positions()->create(['callsign' => 'EKCH_TWR']);
        $shift = $this->layShift($tower, 0, 120)->template;

        // Moving the existing shift is fine, but the new position's shifts overlap.
        $this->savePlan([
            'positions' => [['key' => $tower->id, 'callsign' => 'EKCH_TWR'], ['key' => -1, 'callsign' => 'EKCH_APP']],
            'shifts' => [
                ['id' => $shift->id, 'position' => $tower->id, 'start' => 60, 'end' => 180],
                ['position' => -1, 'start' => 0, 'end' => 120],
                ['position' => -1, 'start' => 90, 'end' => 150],
            ],
        ])->assertSessionHasErrors(['plan' => 'Two shifts on EKCH_APP overlap.']);

        $this->assertSame(1, $this->event->positions()->count());
        $this->assertSame(0, $shift->fresh()->starts_offset);
    }

    public function test_callsigns_must_be_valid_and_unique(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::OpenInterest]);

        $this->savePlan(['positions' => [['key' => -1, 'callsign' => 'tower']]])->assertSessionHasErrors('plan');
        $this->savePlan(['positions' => [['key' => -1, 'callsign' => 'EKCH_TWR'], ['key' => -2, 'callsign' => 'ekch_twr']]])
            ->assertSessionHasErrors(['plan' => 'EKCH_TWR is listed twice.']);
        $this->savePlan(['positions' => [['key' => -1, 'callsign' => 'EKCH_TWR', 'frequency' => '99.1']]])->assertSessionHasErrors('plan');

        $this->assertSame(0, $this->event->positions()->count());
    }

    public function test_shifts_must_fall_within_the_event(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);

        $this->savePlan([
            'positions' => [['key' => -1, 'callsign' => 'EKCH_TWR']],
            'shifts' => [['position' => -1, 'start' => 180, 'end' => 300]],
        ])->assertSessionHasErrors('plan');

        $this->assertSame(0, $this->event->positions()->count());
    }

    public function test_shifts_on_different_positions_may_overlap(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);

        $this->savePlan([
            'positions' => [['key' => -1, 'callsign' => 'EKCH_TWR'], ['key' => -2, 'callsign' => 'EKCH_APP']],
            'shifts' => [['position' => -1, 'start' => 0, 'end' => 120], ['position' => -2, 'start' => 0, 'end' => 120]],
        ])->assertSessionHasNoErrors();
    }

    public function test_shifts_and_positions_left_out_of_the_plan_are_removed(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);
        $tower = $this->event->positions()->create(['callsign' => 'EKCH_TWR']);
        $approach = $this->event->positions()->create(['callsign' => 'EKCH_APP']);
        $keep = $this->layShift($tower, 0, 120)->template;
        $drop = $this->layShift($tower, 120, 240);
        $this->layShift($approach, 0, 120);

        $this->savePlan([
            'positions' => [['key' => $tower->id, 'callsign' => 'EKCH_TWR']],
            'shifts' => [['id' => $keep->id, 'position' => $tower->id, 'start' => 30, 'end' => 150]],
        ])->assertSessionHasNoErrors();

        $this->assertModelMissing($approach);
        $this->assertModelMissing($drop);
        $this->assertSoftDeleted($drop->template);
        $this->assertSame([30, 150], [$keep->fresh()->starts_offset, $keep->fresh()->ends_offset]);
    }

    public function test_saving_a_plan_leaves_other_events_shifts_and_bookings_alone(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);
        $tower = $this->event->positions()->create(['callsign' => 'EKCH_TWR']);
        $other = Event::factory()->withShifts()->create();
        $otherShift = $this->layShift($other->positions()->create(['callsign' => 'ESSA_TWR']), 0, 120);
        $otherShift->update(['user_id' => User::factory()->controller()->create()->id]);

        $this->savePlan([
            'positions' => [['key' => $tower->id, 'callsign' => 'EKCH_TWR']],
            'shifts' => [['position' => $tower->id, 'start' => 0, 'end' => 120]],
        ])->assertSessionHasNoErrors();

        $this->assertNotNull($otherShift->fresh()->user_id);
    }

    public function test_a_shift_of_another_event_cannot_be_moved_through_this_plan(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);
        $tower = $this->event->positions()->create(['callsign' => 'EKCH_TWR']);
        $otherShift = $this->layShift(Event::factory()->create()->positions()->create(['callsign' => 'ESSA_TWR']), 0, 120)->template;

        $this->savePlan([
            'positions' => [['key' => $tower->id, 'callsign' => 'EKCH_TWR']],
            'shifts' => [['id' => $otherShift->id, 'position' => $tower->id, 'start' => 60, 'end' => 180]],
        ])->assertSessionHasErrors(['plan' => 'A shift on EKCH_TWR was removed by someone else. Reload the page and try again.']);

        $otherShift->refresh();
        $this->assertSame([0, 120], [$otherShift->starts_offset, $otherShift->ends_offset]);
        $this->assertNotSame($tower->id, $otherShift->event_position_id);
    }

    public function test_moving_or_removing_a_booked_shift_unbooks_it(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);
        $tower = $this->event->positions()->create(['callsign' => 'EKCH_TWR']);
        $first = tap($this->layShift($tower, 0, 120))->update(['user_id' => User::factory()->controller()->create()->id]);
        $second = tap($this->layShift($tower, 120, 240))->update(['user_id' => User::factory()->controller()->create()->id]);
        $positions = [['key' => $tower->id, 'callsign' => 'EKCH_TWR']];

        // Saving a booked shift where it is keeps the booking.
        $this->savePlan(['positions' => $positions, 'shifts' => [
            ['id' => $first->shift_template_id, 'position' => $tower->id, 'start' => 0, 'end' => 120],
            ['id' => $second->shift_template_id, 'position' => $tower->id, 'start' => 120, 'end' => 240],
        ]])->assertSessionHasNoErrors();
        $this->assertNotNull($first->fresh()->user_id);

        // Moving it releases the booking; removing the other removes its Shift too.
        $this->savePlan(['positions' => $positions, 'shifts' => [['id' => $first->shift_template_id, 'position' => $tower->id, 'start' => 60, 'end' => 180]]])
            ->assertSessionHasNoErrors();

        $first->refresh();
        $this->assertSame(60, $first->template->starts_offset);
        $this->assertTrue($first->starts_at->equalTo($first->occurrence->starts_at->addHour()));
        $this->assertNull($first->user_id);
        $this->assertModelMissing($second);
    }

    public function test_moving_a_booked_shift_leaves_the_bookings_on_other_shifts_alone(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);
        $tower = $this->event->positions()->create(['callsign' => 'EKCH_TWR']);
        $moved = tap($this->layShift($tower, 0, 120))->update(['user_id' => User::factory()->controller()->create()->id]);
        $kept = tap($this->layShift($tower, 120, 240))->update(['user_id' => User::factory()->controller()->create()->id]);
        $other = Event::factory()->withShifts()->create();
        $otherShift = tap($this->layShift($other->positions()->create(['callsign' => 'ESSA_TWR']), 0, 120))
            ->update(['user_id' => User::factory()->controller()->create()->id]);

        $this->savePlan(['positions' => [['key' => $tower->id, 'callsign' => 'EKCH_TWR']], 'shifts' => [
            ['id' => $moved->shift_template_id, 'position' => $tower->id, 'start' => 0, 'end' => 60],
            ['id' => $kept->shift_template_id, 'position' => $tower->id, 'start' => 120, 'end' => 240],
        ]])->assertSessionHasNoErrors();

        $this->assertNull($moved->fresh()->user_id);
        $this->assertNotNull($kept->fresh()->user_id);
        $this->assertNotNull($otherShift->fresh()->user_id);
    }

    public function test_shift_templates_reach_every_date_that_hasnt_started(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);
        [$first, $next, $underWay] = $this->repeatingDates();

        $this->savePlan([
            'positions' => [['key' => -1, 'callsign' => 'EKCH_TWR']],
            'shifts' => [['position' => -1, 'start' => 0, 'end' => 120]],
        ])->assertSessionHasNoErrors();

        $template = ShiftTemplate::query()->sole();
        $this->assertEqualsCanonicalizing([$first->id, $next->id], $template->shifts()->pluck('event_occurrence_id')->all());
        $this->assertSame('2026-11-17 22:00', $template->shifts()->where('event_occurrence_id', $next->id)->sole()->starts_at->format('Y-m-d H:i'));
        $this->assertSame(0, $underWay->shifts()->count());
    }

    public function test_moving_or_removing_a_shift_template_changes_upcoming_dates_but_not_one_under_way(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);
        [$first, $next, $underWay] = $this->repeatingDates();
        $tower = $this->event->positions()->create(['callsign' => 'EKCH_TWR']);
        $moved = $this->layShift($tower, 0, 120);
        $removed = $this->layShift($tower, 120, 240);
        Shift::query()->update(['user_id' => User::factory()->controller()->create()->id]);
        $positions = [['key' => $tower->id, 'callsign' => 'EKCH_TWR']];

        $this->savePlan(['positions' => $positions, 'shifts' => [['id' => $moved->shift_template_id, 'position' => $tower->id, 'start' => 60, 'end' => 180]]])
            ->assertSessionHasNoErrors();

        foreach ([$first, $next] as $occurrence) {
            $shift = $this->shiftOn($moved, $occurrence);
            $this->assertNull($shift->user_id);
            $this->assertTrue($shift->starts_at->equalTo($occurrence->starts_at->addHour()));
            $this->assertFalse($occurrence->shifts()->where('shift_template_id', $removed->shift_template_id)->exists());
        }

        $kept = $this->shiftOn($moved, $underWay);
        $this->assertNotNull($kept->user_id);
        $this->assertTrue($kept->starts_at->equalTo($underWay->starts_at));
        $this->assertNotNull($this->shiftOn($removed, $underWay)->user_id);
        $this->assertSoftDeleted($removed->template);
    }

    public function test_the_planner_counts_the_bookings_on_every_upcoming_date(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);
        [$first, $next, $underWay] = $this->repeatingDates();
        $shift = $this->layShift($this->event->positions()->create(['callsign' => 'EKCH_TWR']), 0, 120);
        Shift::query()->update(['user_id' => User::factory()->controller()->create()->id]);

        $this->actingAs($this->staff)
            ->get("/events/{$this->event->getRouteKey()}/staffing?occurrence={$first->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('positions.0.shifts.0.id', $shift->shift_template_id)
                ->where('positions.0.shifts.0.booking.controller.id', $first->shifts()->sole()->user_id)
                // The date under way keeps its booking whatever happens, so it isn't counted.
                ->where('positions.0.shifts.0.upcomingBookings', 2)
            );
    }

    public function test_a_new_date_gets_the_shift_templates_under_open_booking_and_nothing_under_open_interest(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);
        $first = $this->event->occurrences()->sole();
        $this->layShift($this->event->positions()->create(['callsign' => 'EKCH_TWR']), 60, 120)->update(['user_id' => User::factory()->controller()->create()->id]);
        $dates = fn () => collect([
            ['id' => $first->id, 'starts_at' => $first->starts_at, 'ends_at' => $first->ends_at],
            ['id' => null, 'starts_at' => $first->starts_at->addWeek(), 'ends_at' => $first->ends_at->addWeek()],
        ]);

        app(Staffing::class)->reschedule($this->event, $dates());

        $added = $this->event->occurrences()->whereKeyNot($first->id)->sole();
        $shift = $added->shifts()->sole();
        $this->assertNull($shift->user_id);
        $this->assertTrue($shift->starts_at->equalTo($added->starts_at->addHour()));

        $added->delete();
        $this->event->update(['staffing_mode' => StaffingMode::OpenInterest]);
        app(Staffing::class)->reschedule($this->event, $dates());

        $this->assertSame(0, $this->event->occurrences()->whereKeyNot($first->id)->sole()->shifts()->count());
    }

    public function test_shift_positions_stay_hidden_from_controllers_until_they_have_a_shift(): void
    {
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);

        $this->savePlan(['positions' => [['key' => -1, 'callsign' => 'EKCH_TWR']]])->assertSessionHasNoErrors();
        $position = $this->event->positions()->sole();

        $this->actingAsGuest();
        $this->get("/events/{$this->event->getRouteKey()}")->assertInertia(fn (Assert $page) => $page->has('staffing.positions', 0));

        $this->layShift($position, 0, 120);
        $this->get("/events/{$this->event->getRouteKey()}")->assertInertia(fn (Assert $page) => $page->has('staffing.positions', 1));
    }

    public function test_only_those_who_manage_staffing_can_set_up_staffing(): void
    {
        $controller = User::factory()->controller()->create();
        $this->event->update(['staffing_mode' => StaffingMode::Shifts]);

        $this->actingAs($controller)->get("/events/{$this->event->getRouteKey()}/staffing")->assertForbidden();
        $this->actingAs($controller)->put("/events/{$this->event->getRouteKey()}/staffing", ['mode' => 'shifts'])->assertForbidden();
        $this->savePlan(['positions' => [['key' => -1, 'callsign' => 'EKCH_APP']]], $controller)->assertForbidden();

        $this->assertSame(0, $this->event->positions()->count());
    }
}
