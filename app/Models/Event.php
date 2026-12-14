<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\RepeatInterval;
use App\Enums\StaffingMode;
use App\Events\EventPublished;
use App\Events\StaffingChanged;
use App\Services\Auth\Authorization;
use App\Services\EventBanners;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    /** How long a slug may get before it's cut at a word break. */
    private const int SLUG_LENGTH = 60;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'fir_id',
        'name',
        'event_type_id',
        'description',
        'summary',
        'airports',
        'routes',
        'starts_at',
        'ends_at',
        'timezone',
        'repeats',
        'repeat_count',
        'repeat_until',
        'cancelled_at',
        'banner_path',
        'booking_url',
        'briefing_url',
        'staffing_mode',
        'interest_opens_hours',
        'interest_closes_hours',
    ];

    /**
     * Default values for attributes the database also defaults, so new models carry them.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'staffing_mode' => 'none',
        'repeats' => 'none',
        'timezone' => 'UTC',
        'interest_opens_hours' => 336,
        'interest_closes_hours' => 24,
    ];

    /**
     * Routes are stored as a list of {from, to, route}.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'airports' => 'array',
            'routes' => 'array',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'repeats' => RepeatInterval::class,
            'repeat_count' => 'integer',
            'repeat_until' => 'immutable_date',
            'cancelled_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'staffing_mode' => StaffingMode::class,
            'interest_opens_hours' => 'integer',
            'interest_closes_hours' => 'integer',
        ];
    }

    /**
     * Every event has at least one occurrence: the one on its own dates. Deleting an
     * event removes its banner file.
     */
    protected static function booted(): void
    {
        static::created(function (Event $event) {
            $event->occurrences()->create([
                'starts_at' => $event->starts_at,
                'ends_at' => $event->ends_at,
            ]);
        });

        static::deleted(fn (Event $event) => app(EventBanners::class)->delete($event->banner_path));
    }

    /**
     * Readable links, e.g. /events/42-copenhagen-fly-in. The ID finds the event; the slug,
     * from its current name, is for people and search engines, so renaming moves the link.
     */
    public function getRouteKey(): string
    {
        return rtrim("{$this->id}-{$this->slug()}", '-');
    }

    /**
     * Finds the event by the ID at the start of the link, whatever follows it, so links from
     * before a rename and plain IDs keep working (see RedirectToCurrentEventUrl).
     *
     * @param  mixed  $value
     * @param  string|null  $field
     */
    public function resolveRouteBinding($value, $field = null): ?self
    {
        if ($field !== null) {
            return parent::resolveRouteBinding($value, $field);
        }

        return preg_match('/^(\d+)(?:-|$)/', (string) $value, $match) === 1
            ? $this->whereKey((int) $match[1])->first()
            : null;
    }

    /**
     * The name as a URL slug, cut at a word break to stay short. Empty when the name has no
     * letters or digits a URL can carry.
     */
    public function slug(): string
    {
        $slug = Str::slug($this->name);

        if (strlen($slug) <= self::SLUG_LENGTH) {
            return $slug;
        }

        $cut = substr($slug, 0, self::SLUG_LENGTH + 1);

        return str_contains($cut, '-') ? Str::beforeLast($cut, '-') : substr($slug, 0, self::SLUG_LENGTH);
    }

    /**
     * The FIR that runs the event.
     *
     * @return BelongsTo<Fir, $this>
     */
    public function fir(): BelongsTo
    {
        return $this->belongsTo(Fir::class);
    }

    /**
     * The kind of event. Without one, it shows as General.
     *
     * @return BelongsTo<EventType, $this>
     */
    public function eventType(): BelongsTo
    {
        return $this->belongsTo(EventType::class);
    }

    /**
     * @return HasMany<EventPosition, $this>
     */
    public function positions(): HasMany
    {
        return $this->hasMany(EventPosition::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * @return HasMany<EventSection, $this>
     */
    public function sections(): HasMany
    {
        return $this->hasMany(EventSection::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * The Section each position falls under: the last one sorted before it, or null for
     * positions above the first Section.
     *
     * @param  iterable<EventPosition>  $positions
     * @return array<int, EventSection|null> keyed by position id
     */
    public function sectionsFor(iterable $positions): array
    {
        $sections = $this->sections;
        $result = [];

        foreach ($positions as $position) {
            $result[$position->id] = $sections->last(fn (EventSection $section) => $section->sort < $position->sort);
        }

        return $result;
    }

    /**
     * @return HasMany<EventOccurrence, $this>
     */
    public function occurrences(): HasMany
    {
        // Occurrences read the event to tell whether they're cancelled, so hand it to them.
        return $this->hasMany(EventOccurrence::class)->orderBy('starts_at')->chaperone();
    }

    /**
     * The next Occurrence that hasn't ended and isn't cancelled, or null when there is none
     * or the whole Event is cancelled.
     */
    public function nextOccurrence(): ?EventOccurrence
    {
        return $this->occurrences()->upcoming()->first();
    }

    /**
     * The Occurrence to show a visitor: the next one, else the next one that hasn't ended
     * even though it's cancelled, or the most recent one once they all have. Unlike
     * nextOccurrence(), there is always one to show while the Event has any Occurrences.
     */
    public function occurrenceToShow(): ?EventOccurrence
    {
        $occurrences = $this->occurrences;
        $upcoming = $occurrences->reject(fn (EventOccurrence $occurrence) => $occurrence->hasEnded());

        return $upcoming->first(fn (EventOccurrence $occurrence) => ! $occurrence->isCancelled())
            ?? $upcoming->first()
            ?? $occurrences->last();
    }

    /**
     * Whether the event is still a Draft: visible only to staff who can view or manage events
     * in its FIR, until it's published.
     */
    public function isDraft(): bool
    {
        return $this->published_at === null;
    }

    /**
     * Makes a Draft visible to everyone. Publishing is one-way, and publishing again keeps
     * when it was first published, even when two requests publish at once.
     *
     * @return bool whether this call published it, rather than it already being published
     */
    public function publish(): bool
    {
        $published = static::query()->whereKey($this->getKey())->whereNull('published_at')->update(['published_at' => now()]) > 0;

        $this->forceFill(['published_at' => static::query()->whereKey($this->getKey())->value('published_at')])->syncOriginal();

        if ($published) {
            StaffingChanged::forEvent($this);
            EventPublished::dispatch($this);
        }

        return $published;
    }

    /**
     * Events that aren't Drafts.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->whereNotNull('published_at');
    }

    /**
     * Events the user may see: published ones, plus Drafts in FIRs where they can view or
     * manage events. Guests only see published events.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, ?User $user): void
    {
        if ($user === null) {
            $query->published();

            return;
        }

        $firs = app(Authorization::class)->firsWhere($user, Permission::ManageEvents, Permission::ViewEvents);

        // Held across the hub, so every Draft.
        if ($firs === null) {
            return;
        }

        $query->where(fn (Builder $query) => $query->whereNotNull('published_at')->orWhereIn('fir_id', $firs));
    }

    /**
     * Whether staff called off the whole event. Its dates count as cancelled too.
     */
    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /**
     * Deletes the event with its dates and staffing, and announces those dates, which are gone
     * by then, so Integrations can take down what they put up for them.
     */
    public function remove(): void
    {
        DB::transaction(function () {
            $occurrenceIds = $this->occurrences()->pluck('id')->all();
            $this->delete();
            StaffingChanged::dispatch($occurrenceIds);
        });
    }

    /**
     * Calls off the whole event. Nothing is deleted: bookings, interest and rosters stay so a
     * restored event picks up where it was.
     *
     * @throws ValidationException when every date is already over
     */
    public function cancel(): void
    {
        if ($this->occurrences->every(fn (EventOccurrence $occurrence) => $occurrence->hasEnded())) {
            throw ValidationException::withMessages(['cancel' => 'All of this event’s dates are already over.']);
        }

        $this->update(['cancelled_at' => $this->cancelled_at ?? now()]);
        StaffingChanged::forEvent($this);
    }

    public function restore(): void
    {
        $this->update(['cancelled_at' => null]);
        StaffingChanged::forEvent($this);
    }

    /**
     * Switches how the event is staffed. Data that belongs to the old mode is cleared, so it
     * can't resurface if staff switch back later:
     *
     * - Shifts and their bookings.
     * - Interest and rosters for dates that haven't ended (rosters of past dates stay as a record).
     * - Positions and Sections too, when staffing is switched off.
     */
    public function switchStaffingMode(StaffingMode $mode): void
    {
        if ($this->staffing_mode === $mode) {
            return;
        }

        DB::transaction(function () use ($mode) {
            // Takes turns with saving the staffing plan (see StaffingPlan::save).
            static::query()->lockForUpdate()->findOrFail($this->id);
            PositionShift::query()->whereIn('event_position_id', $this->positions()->select('id'))->delete();

            $upcoming = $this->occurrences()->where('ends_at', '>', now())->pluck('id');
            StaffingInterest::query()->whereIn('event_occurrence_id', $upcoming)->delete();
            RosterEntry::query()->whereIn('event_occurrence_id', $upcoming)->delete();
            $this->occurrences()->whereKey($upcoming)->update(['roster_published_at' => null]);

            if ($mode === StaffingMode::None) {
                $this->positions()->delete();
                $this->sections()->delete();
            }

            $this->update(['staffing_mode' => $mode]);
            StaffingChanged::forEvent($this);
        });
    }

    /**
     * Length of the event in minutes, which bounds the offsets shifts may use.
     */
    public function durationInMinutes(): int
    {
        return (int) $this->starts_at->diffInMinutes($this->ends_at);
    }

    /**
     * Events that aren't cancelled with a date that has not finished and isn't cancelled,
     * by that next date.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function upcoming(Builder $query): void
    {
        $query->whereHas('occurrences', fn (Builder $occurrence) => $occurrence->upcoming())
            ->orderBy(EventOccurrence::query()
                ->select('starts_at')
                ->whereColumn('event_id', 'events.id')
                ->upcoming()
                ->orderBy('starts_at')
                ->limit(1))
            ->with(['occurrences', 'fir', 'eventType']);
    }
}
