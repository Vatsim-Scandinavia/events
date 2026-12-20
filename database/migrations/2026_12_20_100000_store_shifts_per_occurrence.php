<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stores both Staffing Modes as Shifts that belong to an Occurrence (ADR 0004):
 *
 * - `position_shifts` become Shift Templates, which are soft-deleted from now on.
 * - Roster Entries become Shifts with the same ids, so `/api/v1` keeps their ids.
 * - Every existing Occurrence gets a Shift for each Shift Template of its Event, with the
 *   Controller of its Shift Booking, if it had one.
 * - Control Center bookings are keyed `shift:{id}`, so the next push changes nothing upstream.
 *
 * It can't be reversed, because Shifts keep the Roster Entries' ids: restore a backup instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('position_shifts', 'shift_templates');
        Schema::table('shift_templates', fn (Blueprint $table) => $table->softDeletes());

        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_occurrence_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_position_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shift_template_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->timestamps();
            $table->unique(['shift_template_id', 'event_occurrence_id']);
        });

        $this->copyRosterEntries();
        $this->copyShiftTemplates();
        $this->rekeyControlCenterBookings();

        Schema::drop('shift_bookings');
        Schema::drop('roster_entries');
    }

    /**
     * Shifts keep the Roster Entries' ids, so they can't be put back: restore a backup instead.
     */
    public function down(): void
    {
        //
    }

    private function copyRosterEntries(): void
    {
        $columns = ['id', 'event_occurrence_id', 'event_position_id', 'user_id', 'starts_at', 'ends_at', 'created_at', 'updated_at'];

        DB::table('shifts')->insertUsing($columns, DB::table('roster_entries')->select($columns));

        // PostgreSQL's counter doesn't see ids inserted by hand, so the next Shift would take one of them.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("select setval(pg_get_serial_sequence('shifts', 'id'), coalesce(max(id), 0) + 1, false) from shifts");
        }
    }

    /**
     * Past and cancelled Occurrences too, so `/api/v1` lists the same Shifts as before.
     */
    private function copyShiftTemplates(): void
    {
        $now = now();

        DB::table('event_occurrences')
            ->whereIn('event_id', DB::table('event_positions')->whereIn('id', DB::table('shift_templates')->select('event_position_id'))->select('event_id'))
            ->orderBy('id')
            ->chunk(100, function ($occurrences) use ($now) {
                $templates = DB::table('shift_templates')
                    ->join('event_positions', 'event_positions.id', '=', 'shift_templates.event_position_id')
                    ->whereIn('event_positions.event_id', $occurrences->pluck('event_id'))
                    ->select('shift_templates.*', 'event_positions.event_id')
                    ->get()
                    ->groupBy('event_id');
                $bookings = DB::table('shift_bookings')
                    ->whereIn('event_occurrence_id', $occurrences->pluck('id'))
                    ->get()
                    ->keyBy(fn (object $booking) => "{$booking->position_shift_id}:{$booking->event_occurrence_id}");

                $shifts = $occurrences->flatMap(function (object $occurrence) use ($templates, $bookings, $now) {
                    $startsAt = CarbonImmutable::parse($occurrence->starts_at);

                    return $templates->get($occurrence->event_id, collect())->map(fn (object $template) => [
                        'event_occurrence_id' => $occurrence->id,
                        'event_position_id' => $template->event_position_id,
                        'shift_template_id' => $template->id,
                        'user_id' => $bookings->get("{$template->id}:{$occurrence->id}")?->user_id,
                        'starts_at' => $startsAt->addMinutes($template->starts_offset)->toDateTimeString(),
                        'ends_at' => $startsAt->addMinutes($template->ends_offset)->toDateTimeString(),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                });

                foreach ($shifts->chunk(500) as $chunk) {
                    DB::table('shifts')->insert($chunk->values()->all());
                }
            });
    }

    /**
     * A booking whose Shift Booking is already gone keeps its old key, so the next push takes it
     * down from Control Center, as it would have before.
     */
    private function rekeyControlCenterBookings(): void
    {
        DB::table('control_center_bookings')->where('source', 'roster_entry')->update(['source' => 'shift']);

        $pushed = DB::table('control_center_bookings')
            ->join('shift_bookings', 'shift_bookings.id', '=', 'control_center_bookings.source_id')
            ->join('shifts', function ($join) {
                $join->on('shifts.shift_template_id', '=', 'shift_bookings.position_shift_id')
                    ->on('shifts.event_occurrence_id', '=', 'shift_bookings.event_occurrence_id');
            })
            ->where('control_center_bookings.source', 'shift_booking')
            ->select('control_center_bookings.id', 'shifts.id as shift_id')
            ->get();

        foreach ($pushed as $booking) {
            DB::table('control_center_bookings')->where('id', $booking->id)->update(['source' => 'shift', 'source_id' => $booking->shift_id]);
        }
    }
};
