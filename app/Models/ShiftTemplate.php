<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One Shift an Open Booking Event puts on each of its Occurrences. Offsets are minutes from the
 * Occurrence's start. Soft-deleted, so past Shifts keep their link to it.
 */
class ShiftTemplate extends Model
{
    use SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = ['event_position_id', 'starts_offset', 'ends_offset'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_offset' => 'integer',
            'ends_offset' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<EventPosition, $this>
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(EventPosition::class, 'event_position_id');
    }

    /**
     * @return HasMany<Shift, $this>
     */
    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class);
    }

    /**
     * The Shift it puts on the Occurrence, without a Controller.
     *
     * @param  EventOccurrence  $occurrence
     * @return array{event_position_id: int, shift_template_id: int, starts_at: CarbonImmutable, ends_at: CarbonImmutable, user_id: null}
     */
    public function shiftOn(EventOccurrence $occurrence): array
    {
        return [
            'event_position_id' => $this->event_position_id,
            'shift_template_id' => $this->id,
            'starts_at' => $occurrence->starts_at->addMinutes($this->starts_offset),
            'ends_at' => $occurrence->starts_at->addMinutes($this->ends_offset),
            'user_id' => null,
        ];
    }
}
