<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One date an event takes place on. Bookings, interest and rosters belong here,
 * while positions and shifts belong to the event.
 */
class EventOccurrence extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = ['starts_at', 'ends_at', 'cancelled_at', 'roster_published_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'roster_published_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return HasMany<ShiftBooking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(ShiftBooking::class);
    }

    /**
     * @return HasMany<StaffingInterest, $this>
     */
    public function interests(): HasMany
    {
        // Interests read the occurrence for their time offsets, so hand it to them.
        return $this->hasMany(StaffingInterest::class)->chaperone('occurrence');
    }

    /**
     * @return HasMany<RosterEntry, $this>
     */
    public function rosterEntries(): HasMany
    {
        return $this->hasMany(RosterEntry::class)->orderBy('starts_at');
    }

    /**
     * Occurrences that aren't cancelled, on their own or because the whole Event was. The
     * query form of isCancelled().
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function notCancelled(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('cancelled_at'))
            ->whereHas('event', fn (Builder $event) => $event->whereNull($event->qualifyColumn('cancelled_at')));
    }

    /**
     * Occurrences still to come: not cancelled and not yet ended, so including one under way.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function upcoming(Builder $query): void
    {
        $query->notCancelled()
            ->where($query->qualifyColumn('ends_at'), '>', now());
    }

    public function hasStarted(): bool
    {
        return $this->starts_at->lessThanOrEqualTo(now());
    }

    public function hasEnded(): bool
    {
        return $this->ends_at->lessThanOrEqualTo(now());
    }

    /**
     * Cancelled on its own, or because the whole event was.
     */
    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null || $this->event->isCancelled();
    }

    public function interestOpensAt(): CarbonImmutable
    {
        return $this->starts_at->subHours($this->event->interest_opens_hours);
    }

    public function interestClosesAt(): CarbonImmutable
    {
        return $this->starts_at->subHours($this->event->interest_closes_hours);
    }

    /**
     * Whether controllers can currently show interest: 'upcoming', 'open' or 'closed'.
     */
    public function interestWindowState(): string
    {
        return match (true) {
            now()->lessThan($this->interestOpensAt()) => 'upcoming',
            now()->lessThan($this->interestClosesAt()) => 'open',
            default => 'closed',
        };
    }

    public function isRosterPublished(): bool
    {
        return $this->roster_published_at !== null;
    }

    /**
     * Once the occurrence is over its roster is archived and can no longer change.
     */
    public function isRosterArchived(): bool
    {
        return $this->hasEnded();
    }
}
