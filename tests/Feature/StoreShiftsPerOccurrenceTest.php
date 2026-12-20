<?php

namespace Tests\Feature;

use App\Models\ControlCenter\PushedBooking;
use App\Models\Event;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Shift Bookings and Roster Entries become Shifts on their Occurrence (ADR 0004), and what was
 * sent to Control Center stays matched to them.
 */
class StoreShiftsPerOccurrenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_roster_entries_become_shifts_with_their_ids(): void
    {
        $this->makeOldSchema();
        $event = Event::factory()->withOpenInterest()->create();
        $occurrence = $event->occurrences()->sole();
        $tower = $event->positions()->create(['callsign' => 'EKCH_TWR']);
        $controller = User::factory()->controller()->create();
        DB::table('roster_entries')->insert([
            'id' => 40,
            'event_occurrence_id' => $occurrence->id,
            'event_position_id' => $tower->id,
            'user_id' => $controller->id,
            'starts_at' => $occurrence->starts_at,
            'ends_at' => $occurrence->starts_at->addHour(),
        ]);

        $this->migrate();

        $shift = Shift::query()->sole();
        $this->assertSame([40, $occurrence->id, $tower->id, $controller->id, null], [$shift->id, $shift->event_occurrence_id, $shift->event_position_id, $shift->user_id, $shift->shift_template_id]);
        $this->assertTrue($shift->ends_at->equalTo($occurrence->starts_at->addHour()));
        $this->assertFalse(Schema::hasTable('roster_entries'));
        // New Shifts don't take a copied id.
        $this->assertGreaterThan(40, Shift::factory()->create()->id);
    }

    public function test_every_occurrence_gets_a_shift_for_each_old_shift_with_its_booking(): void
    {
        $this->makeOldSchema();
        $event = Event::factory()->withShifts()->create([
            'starts_at' => Carbon::parse('2026-11-10 16:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-11-10 20:00', 'UTC'),
        ]);
        $first = $event->occurrences()->sole();
        $past = $event->occurrences()->create(['starts_at' => Carbon::parse('2026-11-03 16:00', 'UTC'), 'ends_at' => Carbon::parse('2026-11-03 20:00', 'UTC'), 'cancelled_at' => now()]);
        $tower = $event->positions()->create(['callsign' => 'EKCH_TWR']);
        $early = DB::table('position_shifts')->insertGetId(['event_position_id' => $tower->id, 'starts_offset' => 0, 'ends_offset' => 120]);
        $late = DB::table('position_shifts')->insertGetId(['event_position_id' => $tower->id, 'starts_offset' => 120, 'ends_offset' => 240]);
        $controller = User::factory()->controller()->create();
        DB::table('shift_bookings')->insert(['position_shift_id' => $late, 'event_occurrence_id' => $first->id, 'user_id' => $controller->id]);

        $this->migrate();

        $shifts = Shift::query()->orderBy('starts_at')->get()
            ->map(fn (Shift $shift) => [$shift->event_occurrence_id, $shift->shift_template_id, $shift->starts_at->format('Y-m-d H:i'), $shift->ends_at->format('H:i'), $shift->user_id])
            ->all();
        $this->assertSame([
            [$past->id, $early, '2026-11-03 16:00', '18:00', null],
            [$past->id, $late, '2026-11-03 18:00', '20:00', null],
            [$first->id, $early, '2026-11-10 16:00', '18:00', null],
            [$first->id, $late, '2026-11-10 18:00', '20:00', $controller->id],
        ], $shifts);
        $this->assertSame(2, $tower->shiftTemplates()->count());
        $this->assertFalse(Schema::hasTable('shift_bookings'));
    }

    public function test_bookings_sent_to_control_center_are_keyed_by_their_shift(): void
    {
        $this->makeOldSchema();
        $event = Event::factory()->withShifts()->create();
        $occurrence = $event->occurrences()->sole();
        $tower = $event->positions()->create(['callsign' => 'EKCH_TWR']);
        $controller = User::factory()->controller()->create();
        $template = DB::table('position_shifts')->insertGetId(['event_position_id' => $tower->id, 'starts_offset' => 0, 'ends_offset' => 120]);
        $booking = DB::table('shift_bookings')->insertGetId(['position_shift_id' => $template, 'event_occurrence_id' => $occurrence->id, 'user_id' => $controller->id]);
        DB::table('roster_entries')->insert(['id' => 70, 'event_occurrence_id' => $occurrence->id, 'event_position_id' => $tower->id, 'user_id' => $controller->id, 'starts_at' => $occurrence->starts_at, 'ends_at' => $occurrence->ends_at]);
        $this->pushed('shift_booking', $booking, 500);
        $this->pushed('roster_entry', 70, 501);
        // Its Shift Booking was cancelled, but the push hasn't taken it down yet.
        $this->pushed('shift_booking', 999, 502);

        $this->migrate();

        $booked = Shift::query()->where('shift_template_id', $template)->sole();
        $this->assertSame(
            [500 => "shift:{$booked->id}", 501 => 'shift:70', 502 => 'shift_booking:999'],
            PushedBooking::query()->orderBy('upstream_id')->get()->mapWithKeys(fn (PushedBooking $pushed) => [$pushed->upstream_id => "{$pushed->source}:{$pushed->source_id}"])->all(),
        );
    }

    /**
     * Puts back the tables as they were before the migration.
     */
    private function makeOldSchema(): void
    {
        Schema::drop('shifts');
        Schema::table('shift_templates', fn (Blueprint $table) => $table->dropSoftDeletes());
        Schema::rename('shift_templates', 'position_shifts');

        Schema::create('shift_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('position_shift_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_occurrence_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['position_shift_id', 'event_occurrence_id']);
        });

        Schema::create('roster_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_occurrence_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_position_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->timestamps();
        });
    }

    private function pushed(string $source, int $sourceId, int $upstreamId): void
    {
        PushedBooking::query()->create([
            'event_occurrence_id' => 1,
            'source' => $source,
            'source_id' => $sourceId,
            'upstream_id' => $upstreamId,
            'cid' => 1000001,
            'callsign' => 'EKCH_TWR',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHours(2),
            'status' => PushedBooking::Sent,
        ]);
    }

    private function migrate(): void
    {
        $migration = require database_path('migrations/2026_12_20_100000_store_shifts_per_occurrence.php');

        $migration->up();
    }
}
