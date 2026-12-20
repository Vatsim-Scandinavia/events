<?php

namespace App\Models;

use Database\Factories\ShiftFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stretch of time on an ATC Position on one Occurrence, covered by at most one Controller, who
 * either booked it (Open Booking) or was assigned to it (Open Interest). Under Open Booking it
 * comes from a Shift Template.
 */
class Shift extends Model
{
    /** @use HasFactory<ShiftFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = ['event_occurrence_id', 'event_position_id', 'shift_template_id', 'user_id', 'starts_at', 'ends_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }

    /**
     * Once its Occurrence has ended a Shift is the record of who controlled, kept as it is for
     * everyone, Administrators included.
     */
    public function isArchived(): bool
    {
        return $this->occurrence->hasEnded();
    }

    public function hasController(): bool
    {
        return $this->user_id !== null;
    }

    public function hasTemplate(): bool
    {
        return $this->shift_template_id !== null;
    }

    /**
     * @return BelongsTo<EventOccurrence, $this>
     */
    public function occurrence(): BelongsTo
    {
        return $this->belongsTo(EventOccurrence::class, 'event_occurrence_id');
    }

    /**
     * @return BelongsTo<EventPosition, $this>
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(EventPosition::class, 'event_position_id');
    }

    /**
     * The Shift Template it was copied from, even one removed since.
     *
     * @return BelongsTo<ShiftTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ShiftTemplate::class, 'shift_template_id')->withTrashed();
    }

    /**
     * The Controller who covers it, if anyone does.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
