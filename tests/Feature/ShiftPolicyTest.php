<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Fir;
use App\Models\Shift;
use App\Models\User;
use App\Policies\ShiftPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\LaysOutShifts;
use Tests\TestCase;

class ShiftPolicyTest extends TestCase
{
    use LaysOutShifts;
    use RefreshDatabase;

    /**
     * Who asks, when (before the EKDK event starts, while it runs, or after it has ended), and
     * whether they may cancel the booking then. The event runs 16:00–20:00z on 10 November.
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
            'Hub-wide Event Staff during the event' => ['hub-staff', 'during', true],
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

        $this->travelTo(Carbon::parse(match ($when) {
            'before' => '2026-11-10 15:59',
            'during' => '2026-11-10 17:00',
            'after' => '2026-11-10 20:00',
        }, 'UTC'));

        $this->assertSame($allowed, Gate::forUser($user)->allows('deleteBooking', $booking));
    }

    public function test_shifts_are_checked_by_the_shift_policy(): void
    {
        $this->assertInstanceOf(ShiftPolicy::class, Gate::getPolicyFor(Shift::class));
    }

    private function bookingFor(User $controller, Fir $fir): Shift
    {
        $event = Event::factory()->withShifts()->for($fir)->create([
            'starts_at' => Carbon::parse('2026-11-10 16:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-11-10 20:00', 'UTC'),
        ]);
        $shift = $this->layShift($event->positions()->create(['callsign' => 'EKCH_TWR', 'frequency' => '118.105']), 0, 120);

        return tap($shift)->update(['user_id' => $controller->id]);
    }
}
