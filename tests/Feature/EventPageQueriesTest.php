<?php

namespace Tests\Feature;

use App\Enums\StaffingMode;
use App\Models\ControlCenter\VatsimMember;
use App\Models\Event;
use App\Models\Fir;
use App\Models\User;
use App\Services\Integrations\ControlCenter\ControlCenter;
use App\Services\Integrations\Integrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The event page asks the database as much for a large event as for a small one, whatever it
 * says about each position.
 */
class EventPageQueriesTest extends TestCase
{
    use RefreshDatabase;

    private const string PositionNote = 'Needs S2; rated S1 in Control Center.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-01 12:00', 'UTC'));
        config(['integrations.settings.control-center' => []]);
    }

    /**
     * @return array<string, array{0: StaffingMode, 1: bool}>
     */
    public static function staffing(): array
    {
        return [
            'shifts' => [StaffingMode::Shifts, false],
            'shifts, with notes from Control Center' => [StaffingMode::Shifts, true],
            'open interest' => [StaffingMode::OpenInterest, false],
            'open interest, with notes from Control Center' => [StaffingMode::OpenInterest, true],
        ];
    }

    #[DataProvider('staffing')]
    public function test_more_positions_take_no_more_queries(StaffingMode $mode, bool $withNotes): void
    {
        $fir = Fir::factory()->create(['icao' => 'EKDK']);
        $viewer = User::factory()->controller()->create();
        VatsimMember::query()->create(['cid' => $viewer->id, 'rating' => 'S1', 'active_areas' => ['denmark'], 'endorsements' => [], 'synced_at' => now()]);
        app(Integrations::class)->save(
            app(ControlCenter::class),
            ['url' => 'https://cc.example', 'token' => 'cc-key', 'areas' => 'denmark = EKDK'],
            enabled: $withNotes,
            features: ['roster', 'bookings'],
            removalLimit: 25,
        );
        $small = $this->staffedEvent($fir, $mode, 2, $viewer);
        $large = $this->staffedEvent($fir, $mode, 10, $viewer);
        $note = $withNotes ? self::PositionNote : null;

        // The first visit fills the cache, which later ones read from.
        $this->queriesToShow($small, $viewer, 2, $note);

        $this->assertSame($this->queriesToShow($small, $viewer, 2, $note), $this->queriesToShow($large, $viewer, 10, $note));
    }

    /**
     * An event with every position staffed, by the viewer and others in turn.
     */
    private function staffedEvent(Fir $fir, StaffingMode $mode, int $positions, User $viewer): Event
    {
        $event = Event::factory()->create([
            'fir_id' => $fir->id,
            'staffing_mode' => $mode,
            'starts_at' => Carbon::parse('2026-11-10 16:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-11-10 20:00', 'UTC'),
        ]);
        $occurrence = $event->occurrences()->sole();
        $occurrence->update(['roster_published_at' => now()]);

        foreach (range(1, $positions) as $number) {
            $position = $event->positions()->create(['callsign' => "EKCH_{$number}_TWR", 'sort' => $number]);
            $controller = $number % 2 === 0 ? $viewer : User::factory()->controller()->create();

            if ($mode === StaffingMode::Shifts) {
                $shift = $position->shifts()->create(['starts_offset' => 0, 'ends_offset' => 120]);
                $occurrence->bookings()->create(['position_shift_id' => $shift->id, 'user_id' => $controller->id]);

                continue;
            }

            $occurrence->rosterEntries()->create([
                'event_position_id' => $position->id,
                'user_id' => $controller->id,
                'starts_at' => $occurrence->starts_at,
                'ends_at' => $occurrence->ends_at,
            ]);
        }

        return $event;
    }

    /**
     * How many queries a visit to the event's page takes, having checked what it shows.
     */
    private function queriesToShow(Event $event, User $viewer, int $positions, ?string $note): int
    {
        $this->startNewRequest();
        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($viewer->fresh())->get("/events/{$event->getRouteKey()}");

        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('staffing.positions', $positions)
            ->where('staffing.positions.'.($positions - 1).'.note', $note)
        );

        return $queries;
    }
}
