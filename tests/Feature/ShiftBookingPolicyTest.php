<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Fir;
use App\Models\ShiftBooking;
use App\Models\User;
use App\Policies\ShiftBookingPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ShiftBookingPolicyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Who asks, when (before the EKDK event starts, while it runs, or after it has ended), and
     * whether they may cancel the booking then.
     *
     * @return array<string, array{string, string, bool}>
     */
    public static function matrix(): array
    {
        return [
            'booking controller before the start' => ['booker', 'before', true],
            'booking controller during the event' => ['booker', 'during', false],
            'booking controller after the end' => ['booker', 'after', false],
            'another controller before the start' => ['other-controller', 'before', false],
            'EKDK Event Staff before the start' => ['ekdk-staff', 'before', true],
            'EKDK Event Staff during the event' => ['ekdk-staff', 'during', true],
            'EKDK Event Staff after the end' => ['ekdk-staff', 'after', false],
            'ESAA Event Staff during the event' => ['esaa-staff', 'during', false],
            'hub-wide Event Staff during the event' => ['hub-staff', 'during', true],
        ];
    }

    #[DataProvider('matrix')]
    public function test_who_may_cancel_a_booking_depends_on_whose_it_is_and_how_far_the_event_has_got(string $actor, string $when, bool $allowed): void
    {
        $this->travelTo(Carbon::parse('2026-11-01 12:00', 'UTC'));
        $ekdk = Fir::factory()->create(['icao' => 'EKDK']);
        $esaa = Fir::factory()->create(['icao' => 'ESAA']);
        $booker = User::factory()->controller()->create();
        $booking = $this->bookingFor($booker, $ekdk);

        $user = match ($actor) {
            'booker' => $booker,
            'other-controller' => User::factory()->controller()->create(),
            'ekdk-staff' => User::factory()->staff($ekdk)->create(),
            'esaa-staff' => User::factory()->staff($esaa)->create(),
            'hub-staff' => User::factory()->staff()->create(),
        };

        // The event runs 16:00–20:00z on 10 November.
        $this->travelTo(Carbon::parse(match ($when) {
            'before' => '2026-11-10 15:59',
            'during' => '2026-11-10 17:00',
            'after' => '2026-11-10 20:00',
        }, 'UTC'));

        $this->assertSame($allowed, Gate::forUser($user)->allows('delete', $booking));
    }

    public function test_shift_bookings_are_checked_by_the_shift_booking_policy(): void
    {
        $this->assertInstanceOf(ShiftBookingPolicy::class, Gate::getPolicyFor(ShiftBooking::class));
    }

    private function bookingFor(User $controller, Fir $fir): ShiftBooking
    {
        $event = Event::factory()->withShifts()->for($fir)->create([
            'starts_at' => Carbon::parse('2026-11-10 16:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-11-10 20:00', 'UTC'),
        ]);
        $shift = $event->positions()->create(['callsign' => 'EKCH_TWR', 'frequency' => '118.105'])
            ->shifts()->create(['starts_offset' => 0, 'ends_offset' => 120]);

        return ShiftBooking::create([
            'position_shift_id' => $shift->id,
            'event_occurrence_id' => $event->occurrences()->sole()->id,
            'user_id' => $controller->id,
        ]);
    }
}
