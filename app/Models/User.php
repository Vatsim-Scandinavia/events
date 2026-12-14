<?php

namespace App\Models;

use App\Enums\ControllerRating;
use App\Enums\NameDisplay;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Socialite\Two\User as SocialiteUser;

#[Fillable(['id', 'name', 'first_name', 'name_display', 'email', 'rating', 'subdivision', 'timezone'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    /** The id is the Member's CID (see ADR 0001). */
    public $incrementing = false;

    /**
     * First name is how a name is shown until someone picks otherwise, as the column defaults to,
     * so a user not saved yet is shown the same way.
     *
     * @var array<string, string>
     */
    protected $attributes = ['name_display' => 'first_name'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'rating' => ControllerRating::class,
            'name_display' => NameDisplay::class,
        ];
    }

    /**
     * @return HasMany<ShiftBooking, $this>
     */
    public function shiftBookings(): HasMany
    {
        return $this->hasMany(ShiftBooking::class);
    }

    /**
     * @return HasMany<RoleAssignment, $this>
     */
    public function roleAssignments(): HasMany
    {
        return $this->hasMany(RoleAssignment::class);
    }

    /**
     * Where the user is a Controller by a stored grant. The Controller Rule and Administrator
     * make someone a Controller too, without one (see App\Services\Auth\Controllers).
     *
     * @return HasMany<ControllerGrant, $this>
     */
    public function controllerGrants(): HasMany
    {
        return $this->hasMany(ControllerGrant::class);
    }

    /**
     * The Account for the CID a Sign-in Provider vouches for, created on their first sign-in, with the
     * Member Details it sent written onto it. When another session's first sign-in creates the Account
     * between the lookup and the save, the details go onto that one instead. The save runs in its own
     * transaction, a savepoint inside another, so PostgreSQL doesn't abort the enclosing one when it fails.
     */
    public static function signIn(SocialiteUser $member): self
    {
        $user = static::query()->firstOrNew(['id' => $member->getId()]);

        try {
            return $user->getConnection()->transaction(fn () => $user->applySignInDetails($member));
        } catch (UniqueConstraintViolationException) {
            return static::query()->findOrFail($member->getId())->applySignInDetails($member);
        }
    }

    /**
     * Write the Member Details a Sign-in Provider sent onto the Account and save it. A rating the
     * Hub doesn't know leaves the one it has; the Controller Rule is worked out live from these.
     */
    private function applySignInDetails(SocialiteUser $member): self
    {
        $this->fill([
            'name' => $member->getName(),
            'first_name' => $member->firstName,
            'email' => $member->getEmail(),
            'subdivision' => $member->subdivision,
        ]);

        if ($member->rating !== null) {
            $this->rating = $member->rating;
        }

        $this->save();

        return $this;
    }

    /**
     * The roles the user holds, once per assignment. The pivot's fir_id is the FIR a role
     * applies in, or null when it applies across the hub.
     *
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_assignments')->withPivot('fir_id')->withTimestamps();
    }

    /**
     * The time zone event times are shown in: the one they picked, or UTC (zulu).
     */
    public function displayTimezone(): string
    {
        return $this->timezone ?? 'UTC';
    }

    /**
     * The name everyone else sees, as the user chose: their full name, their first name, or
     * just their CID. Until VATSIM has shared a first name, it is the first word of the name.
     * Passing a choice shows the name as it would be with that one instead.
     */
    public function displayName(?NameDisplay $display = null): string
    {
        return match ($display ?? $this->name_display) {
            NameDisplay::FullName => $this->name,
            NameDisplay::FirstName => $this->first_name ?: strtok($this->name, ' '),
            NameDisplay::CidOnly => (string) $this->id,
        };
    }

    /**
     * Whether the CID goes beside the name, which it does unless the name shown is the CID.
     */
    public function showsCidBesideName(?NameDisplay $display = null): bool
    {
        return ($display ?? $this->name_display) !== NameDisplay::CidOnly;
    }

    /**
     * The display name followed by the CID in brackets, or the CID alone when that is the name.
     */
    public function displayNameWithCid(?NameDisplay $display = null): string
    {
        return $this->showsCidBesideName($display) ? "{$this->displayName($display)} ({$this->id})" : $this->displayName($display);
    }
}
