<?php

namespace Tests\Feature\Staffing;

use App\Enums\NameDisplay;
use App\Models\Event;
use App\Models\EventOccurrence;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\LaysOutShifts;
use Tests\TestCase;

class ShiftBookingTest extends TestCase
{
    use LaysOutShifts;
    use RefreshDatabase;

    private Event $event;

    private EventOccurrence $occurrence;

    private Shift $towerEarly;

    private Shift $towerLate;

    private Shift $approachEarly;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-01 12:00', 'UTC'));

        // 16:00–20:00z on 10 November.
        $this->event = Event::factory()->withShifts()->create([
            'starts_at' => Carbon::parse('2026-11-10 16:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-11-10 20:00', 'UTC'),
        ]);
        $this->occurrence = $this->event->occurrences()->sole();

        $tower = $this->event->positions()->create(['callsign' => 'EKCH_TWR', 'frequency' => '118.105']);
        $approach = $this->event->positions()->create(['callsign' => 'EKCH_APP', 'frequency' => '119.805']);

        $this->towerEarly = $this->layShift($tower, 0, 120);
        $this->towerLate = $this->layShift($tower, 120, 240);
        $this->approachEarly = $this->layShift($approach, 60, 180);
    }

    private function book(User $user, Shift $shift, ?EventOccurrence $occurrence = null)
    {
        $shift = $occurrence ? $this->shiftOn($shift, $occurrence) : $shift;

        return $this->actingAs($user)->post("/shifts/{$shift->id}/booking");
    }

    private function bookedCount(): int
    {
        return Shift::query()->whereNotNull('user_id')->count();
    }

    public function test_a_controller_can_book_a_free_shift(): void
    {
        $controller = User::factory()->controller()->create();

        $this->book($controller, $this->towerEarly)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($controller->id, $this->towerEarly->fresh()->user_id);
    }

    public function test_a_shift_someone_else_booked_cannot_be_booked(): void
    {
        $this->book(User::factory()->controller()->create(), $this->towerEarly)->assertSessionHasNoErrors();

        $this->book(User::factory()->controller()->create(), $this->towerEarly)
            ->assertSessionHasErrors(['booking' => 'Someone else has already booked this shift.']);
        $this->assertSame(1, $this->bookedCount());
    }

    public function test_losing_a_race_for_the_same_shift_shows_it_as_taken(): void
    {
        $rival = User::factory()->controller()->create();

        $raced = false;

        // The rival's booking lands after the checks but before this one.
        DB::beforeExecuting(function (string $query) use ($rival, &$raced) {
            if ($raced || ! preg_match('/^update [`"]shifts[`"] set [`"]user_id[`"]/', $query)) {
                return;
            }

            $raced = true;
            DB::table('shifts')->where('id', $this->towerEarly->id)->update(['user_id' => $rival->id]);
        });

        $loser = User::factory()->controller()->create();

        $this->book($loser, $this->towerEarly)
            ->assertSessionHasErrors(['booking' => 'Someone else has already booked this shift.']);
        $this->assertNotSame($loser->id, $this->towerEarly->fresh()->user_id);
    }

    public function test_back_to_back_shifts_can_be_booked_by_the_same_controller(): void
    {
        $controller = User::factory()->controller()->create();

        $this->book($controller, $this->towerEarly)->assertSessionHasNoErrors();
        $this->book($controller, $this->towerLate)->assertSessionHasNoErrors();

        $this->assertSame(2, $controller->shifts()->count());
    }

    public function test_a_controller_cannot_book_overlapping_shifts(): void
    {
        $controller = User::factory()->controller()->create();

        $this->book($controller, $this->towerEarly)->assertSessionHasNoErrors();
        $this->book($controller, $this->approachEarly)->assertSessionHasErrors('booking');

        $this->assertSame(1, $controller->shifts()->count());
    }

    public function test_the_overlap_message_uses_the_controllers_time_zone(): void
    {
        $controller = User::factory()->controller()->withTimezone('Europe/Copenhagen')->create();

        $this->book($controller, $this->towerEarly);
        $this->book($controller, $this->approachEarly)
            ->assertSessionHasErrors(['booking' => 'This shift overlaps your shift on EKCH_TWR (17:00–19:00 CET).']);
    }

    public function test_shift_times_are_shown_in_the_viewers_time_zone(): void
    {
        $this->actingAs(User::factory()->withTimezone('Europe/Copenhagen')->create())
            ->get("/events/{$this->event->getRouteKey()}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('staffing.occurrence.time', '17:00–21:00 CET')
                ->where('staffing.positions.0.shifts.0.time', '17:00–19:00 CET')
                // Offsets stay in minutes from the start for anything that edits them.
                ->where('staffing.positions.0.shifts.0.startOffset', 0)
            );
    }

    public function test_overlaps_are_checked_against_bookings_on_other_events(): void
    {
        $controller = User::factory()->controller()->create();

        $other = Event::factory()->withShifts()->create([
            'starts_at' => Carbon::parse('2026-11-10 17:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-11-10 19:00', 'UTC'),
        ]);
        $otherShift = $this->layShift($other->positions()->create(['callsign' => 'ESSA_TWR']), 0, 60);

        $this->book($controller, $this->towerEarly)->assertSessionHasNoErrors();
        $this->book($controller, $otherShift, $other->occurrences()->sole())->assertSessionHasErrors('booking');
    }

    public function test_a_shift_can_only_be_booked_once_per_occurrence(): void
    {
        $this->book(User::factory()->controller()->create(), $this->towerEarly)->assertSessionHasNoErrors();
        $this->book(User::factory()->controller()->create(), $this->towerEarly)->assertSessionHasErrors('booking');

        $this->assertSame(1, $this->bookedCount());
    }

    public function test_only_the_next_occurrence_can_be_booked(): void
    {
        $nextWeek = $this->event->occurrences()->create([
            'starts_at' => Carbon::parse('2026-11-17 16:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-11-17 20:00', 'UTC'),
        ]);
        $nextWeek->shifts()->create($this->towerEarly->template->shiftOn($nextWeek));

        $this->book(User::factory()->controller()->create(), $this->towerEarly)->assertSessionHasNoErrors();
        $this->book(User::factory()->controller()->create(), $this->towerEarly, $nextWeek)->assertSessionHasErrors('booking');

        // Once the first date is over, the one after it opens for booking.
        $this->travelTo(Carbon::parse('2026-11-10 20:00', 'UTC'));
        $this->book(User::factory()->controller()->create(), $this->towerEarly, $nextWeek)->assertSessionHasNoErrors();

        $this->assertSame(2, $this->bookedCount());
    }

    public function test_booking_closes_when_the_event_starts(): void
    {
        $this->travelTo(Carbon::parse('2026-11-10 16:00', 'UTC'));

        $this->book(User::factory()->controller()->create(), $this->towerLate)->assertSessionHasErrors('booking');
    }

    public function test_observers_and_visitors_cannot_book(): void
    {
        $this->book(User::factory()->create(), $this->towerEarly)->assertForbidden();

        $this->actingAsGuest();
        $this->post("/shifts/{$this->towerEarly->id}/booking")->assertRedirect('/sign-in');

        $this->assertSame(0, $this->bookedCount());
    }

    public function test_shifts_cannot_be_booked_when_the_event_takes_open_interest(): void
    {
        $this->event->update(['staffing_mode' => 'open_interest']);

        $this->book(User::factory()->controller()->create(), $this->towerEarly)->assertSessionHasErrors('booking');
    }

    public function test_a_shift_staff_assigned_cannot_be_booked(): void
    {
        $assigned = Shift::factory()->on($this->towerEarly->position)->create(['starts_at' => $this->occurrence->starts_at->addHours(3), 'ends_at' => $this->occurrence->ends_at]);

        $this->book(User::factory()->controller()->create(), $assigned)->assertSessionHasErrors('booking');
        $this->assertNull($assigned->fresh()->user_id);
    }

    public function test_controllers_can_cancel_their_own_booking_until_the_event_starts(): void
    {
        $controller = User::factory()->controller()->create();
        $booking = tap($this->towerEarly)->update(['user_id' => $controller->id]);

        $this->actingAs(User::factory()->controller()->create())->delete("/shifts/{$booking->id}/booking")->assertForbidden();

        $this->travelTo(Carbon::parse('2026-11-10 16:30', 'UTC'));
        $this->actingAs($controller)->delete("/shifts/{$booking->id}/booking")->assertForbidden();

        $this->travelTo(Carbon::parse('2026-11-10 15:59', 'UTC'));
        $this->actingAs($controller)->delete("/shifts/{$booking->id}/booking")->assertRedirect();

        $this->assertNull($booking->fresh()->user_id);
    }

    public function test_an_assigned_shift_cannot_be_cancelled_as_a_booking(): void
    {
        $controller = User::factory()->controller()->create();
        $assigned = Shift::factory()->on($this->towerEarly->position)->coveredBy($controller)->create();

        $this->actingAs($controller)->delete("/shifts/{$assigned->id}/booking")->assertSessionHasErrors('booking');
        $this->actingAs(User::factory()->admin()->create())->delete("/shifts/{$assigned->id}/booking")->assertSessionHasErrors('booking');

        $this->assertSame($controller->id, $assigned->fresh()->user_id);
    }

    public function test_staff_can_remove_any_booking_during_the_event(): void
    {
        $booking = tap($this->towerEarly)->update(['user_id' => User::factory()->controller()->create()->id]);

        $this->travelTo(Carbon::parse('2026-11-10 17:00', 'UTC'));
        $this->actingAs(User::factory()->staff()->create())->delete("/shifts/{$booking->id}/booking")->assertRedirect();

        $this->assertNull($booking->fresh()->user_id);
    }

    public function test_cancelling_too_late_is_forbidden_with_a_message(): void
    {
        $controller = User::factory()->controller()->create();
        $booking = tap($this->towerEarly)->update(['user_id' => $controller->id]);

        $this->actingAs(User::factory()->controller()->create())->deleteJson("/shifts/{$booking->id}/booking")
            ->assertForbidden()
            ->assertJson(['message' => 'You can no longer cancel this booking.']);

        $this->travelTo(Carbon::parse('2026-11-10 16:30', 'UTC'));
        $this->actingAs($controller)->deleteJson("/shifts/{$booking->id}/booking")
            ->assertForbidden()
            ->assertJson(['message' => 'You can no longer cancel this booking.']);

        $this->travelTo(Carbon::parse('2026-11-10 20:00', 'UTC'));
        $this->actingAs(User::factory()->staff()->create())->deleteJson("/shifts/{$booking->id}/booking")
            ->assertForbidden()
            ->assertJson(['message' => 'Bookings are archived once the event has ended.']);

        $this->assertNotNull($booking->fresh()->user_id);
    }

    public function test_bookings_stay_archived_even_for_administrators(): void
    {
        $admin = User::factory()->admin()->create();
        $booking = tap($this->towerEarly)->update(['user_id' => User::factory()->controller()->create()->id]);
        $this->travelTo(Carbon::parse('2026-11-10 20:00', 'UTC'));

        $this->actingAs($admin)->get("/events/{$this->event->getRouteKey()}")
            ->assertInertia(fn (Assert $page) => $page->where('staffing.positions.0.shifts.0.booking.canCancel', false));
        $this->actingAs($admin)->deleteJson("/shifts/{$booking->id}/booking")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['booking' => 'Bookings are archived once the event has ended.']);

        $this->assertNotNull($booking->fresh()->user_id);
    }

    public function test_the_page_offers_cancelling_only_the_bookings_the_viewer_may_cancel(): void
    {
        $controller = User::factory()->controller()->create();
        $this->towerEarly->update(['user_id' => $controller->id]);
        $offered = fn (User $viewer, bool $canCancel) => $this->actingAs($viewer)->get("/events/{$this->event->getRouteKey()}")
            ->assertInertia(fn (Assert $page) => $page->where('staffing.positions.0.shifts.0.booking.canCancel', $canCancel));

        $offered($controller, true);
        $offered(User::factory()->controller()->create(), false);
    }

    public function test_the_event_page_says_a_cancelled_date_is_cancelled_rather_than_started(): void
    {
        $this->occurrence->update(['cancelled_at' => now()]);

        $this->actingAs(User::factory()->controller()->create())
            ->get("/events/{$this->event->getRouteKey()}")
            ->assertInertia(fn (Assert $page) => $page->where('staffing.booking.refusal.reason', 'cancelled'));
    }

    public function test_everyone_can_see_who_booked_each_shift(): void
    {
        $controller = User::factory()->controller()->create(['name' => 'Jane Controller', 'id' => 1234567]);
        $this->towerEarly->update(['user_id' => $controller->id]);

        $this->get("/events/{$this->event->getRouteKey()}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('staffing.mode', 'shifts')
                ->where('staffing.booking.refusal.reason', 'sign_in_needed')
                ->where('staffing.positions.0.callsign', 'EKCH_TWR')
                ->where('staffing.positions.0.shifts.0.time', '16:00–18:00z')
                ->where('staffing.positions.0.shifts.0.booking.controller.name', 'Jane')
                ->where('staffing.positions.0.shifts.0.booking.controller.cid', 1234567)
                ->where('staffing.positions.0.shifts.0.booking.isMine', false)
                ->where('staffing.positions.0.shifts.1.booking', null)
            );
    }

    /**
     * @return array<string, array{NameDisplay, string, bool}>
     */
    public static function nameDisplays(): array
    {
        return [
            'full name' => [NameDisplay::FullName, 'Jane Controller', true],
            'first name' => [NameDisplay::FirstName, 'Jane', true],
            'CID only' => [NameDisplay::CidOnly, '1234567', false],
        ];
    }

    #[DataProvider('nameDisplays')]
    public function test_a_booking_shows_the_controller_as_they_chose_and_never_more(NameDisplay $display, string $shown, bool $showCid): void
    {
        $controller = User::factory()->controller()->create(['name' => 'Jane Controller', 'first_name' => 'Jane', 'name_display' => $display, 'id' => 1234567]);
        $this->towerEarly->update(['user_id' => $controller->id]);

        $page = $this->get("/events/{$this->event->getRouteKey()}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('staffing.positions.0.shifts.0.booking.controller.name', $shown)
                // The CID goes beside the name, unless the name already is the CID.
                ->where('staffing.positions.0.shifts.0.booking.controller.showCid', $showCid)
            );

        // Nowhere on the page, not just in that prop.
        if ($display !== NameDisplay::FullName) {
            $page->assertDontSee('Jane Controller');
        }
    }
}
