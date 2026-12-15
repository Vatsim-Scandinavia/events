<?php

namespace App\Services\Auth;

use App\Enums\ControllerAccessOrigin;
use App\Enums\ControllerRating;
use App\Models\ControllerAccess;
use App\Models\Event;
use App\Models\Fir;
use App\Models\User;
use App\Services\Integrations\Integrations;
use App\Services\VaccIdentity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Who is a Controller: a User with Controller Access, so they may staff events (book shifts, show
 * interest, be rostered), Hub-wide or in a FIR. Controller Access is not a role. A User has it
 * there when:
 *
 * - it follows from their Controller Rating: S1 or above in the vACC's subdivision, Hub-wide,
 *   worked out live from their details while an Administrator has that rule switched on; or
 * - it's stored for them there, either automatic, given by an Integration feature, or manual.
 *
 * One source decides automatic Controller Access at a time: the rule for Controller Ratings, or an
 * Integration feature (such as Control Center's roster sync). While a feature is in charge the rule
 * steps aside, and the feature owns all stored automatic Controller Access, including what an
 * earlier one gave. Manual Controller Access is never a feature's to touch, and switching the
 * feature off turns what it gave into manual Controller Access, so nobody loses it without an
 * Administrator deciding so.
 *
 * Administrators may staff every event too, but aren't Controllers by any of these: Gate::before
 * lets them through the `staff` ability. Queries can't ask the gate, so controllersFor and
 * onlyByRuleCount count them themselves.
 */
class Controllers
{
    public function __construct(private VaccIdentity $identity, private Integrations $integrations, private Authorization $authorization) {}

    /**
     * The Integration feature deciding Controller Access, or null when the rule for Controller
     * Ratings does.
     */
    public function source(): ?ControllerAccessSource
    {
        return $this->integrations->controllerAccessSource();
    }

    /**
     * The rule for Controller Ratings decides: it's switched on, there's a subdivision to check
     * against, and no Integration feature is in charge, or the one switched on hasn't decided
     * anything yet.
     */
    public function ruleIsInCharge(): bool
    {
        return ! $this->sourceIsInCharge() && $this->identity->accessByRatingIsOn() && $this->subdivision() !== null;
    }

    /**
     * An Integration feature that decides Controller Access is switched on and has decided.
     */
    public function sourceIsInCharge(): bool
    {
        return $this->source()?->hasDecided() ?? false;
    }

    /**
     * Whether the user's Controller Rating gives them Controller Access, Hub-wide.
     */
    public function ruleApplies(User $user): bool
    {
        return $this->ruleIsInCharge()
            && $user->subdivision !== null
            && strtoupper($user->subdivision) === $this->subdivision()
            && ($user->rating?->value ?? 0) >= ControllerRating::S1->value;
    }

    /**
     * Whether the user is a Controller there. Administrators aren't, but may staff anyway through
     * Gate::before.
     */
    public function isController(User $user, Where $where): bool
    {
        return $this->ruleApplies($user)
            || $user->controllerAccesses->contains(fn (ControllerAccess $access) => $where->covers($access->fir_id));
    }

    /**
     * Whether the user may staff the event: a Controller Hub-wide, or in the FIR that runs it.
     */
    public function isControllerFor(User $user, Event $event): bool
    {
        return $this->isController($user, Where::in($event->fir));
    }

    /**
     * Everyone who may staff the event: its Controllers, by the same rules as isControllerFor,
     * and Administrators, whom Gate::before lets staff but who this query must count itself.
     *
     * @return Builder<User>
     */
    public function controllersFor(Event $event): Builder
    {
        return User::query()->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $this->authorization->whereAdministrator($query))
            ->orWhereHas('controllerAccesses', fn (Builder $access) => $access->where(fn (Builder $access) => $access
                ->whereNull('fir_id')
                ->orWhere('fir_id', $event->fir_id)))
            ->when($this->ruleIsInCharge(), fn (Builder $query) => $query->orWhere(fn (Builder $query) => $this->whereRuleApplies($query))));
    }

    /**
     * How many Users have Controller Access only by their Controller Rating, and so would no longer
     * be able to staff events if that rule were switched off. Administrators would, so they aren't
     * counted.
     */
    public function onlyByRuleCount(): int
    {
        if (! $this->ruleIsInCharge()) {
            return 0;
        }

        return User::query()
            ->where(fn (Builder $query) => $this->whereRuleApplies($query))
            ->whereDoesntHave('controllerAccesses')
            ->whereNot(fn (Builder $query) => $this->authorization->whereAdministrator($query))
            ->count();
    }

    /**
     * A user just signed in, so the source in charge may bring their Controller Access up to date
     * at once.
     */
    public function signedIn(User $user): void
    {
        $this->source()?->syncController($user);
    }

    /**
     * The automatic Controller Access to give and take away so that it's exactly what is wanted,
     * for everyone or only one user. Manual Controller Access in a wanted place already covers it.
     *
     * @param  Collection<int, array{user: User, fir: Fir|null}>  $wanted
     * @return array{add: list<array{user: User, fir: Fir|null}>, remove: Collection<int, ControllerAccess>, existing: int}
     */
    public function planAutomaticAccess(Collection $wanted, ?User $only = null): array
    {
        $held = ControllerAccess::query()
            ->where('origin', ControllerAccessOrigin::Automatic)
            ->when($only, fn (Builder $query) => $query->where('user_id', $only->id))
            ->get();

        $key = fn (int $userId, ?int $firId) => $userId.':'.($firId ?? 0);
        $wantedKeys = $wanted->map(fn (array $access) => $key($access['user']->id, $access['fir']?->id));
        $heldKeys = $held->map(fn (ControllerAccess $access) => $key($access->user_id, $access->fir_id));

        return [
            'add' => $wanted->reject(fn (array $access) => $heldKeys->contains($key($access['user']->id, $access['fir']?->id)))->values()->all(),
            'remove' => $held->reject(fn (ControllerAccess $access) => $wantedKeys->contains($key($access->user_id, $access->fir_id)))->values(),
            'existing' => $held->count(),
        ];
    }

    /**
     * Carry out a plan from planAutomaticAccess.
     *
     * @param  array{add: list<array{user: User, fir: Fir|null}>, remove: Collection<int, ControllerAccess>, existing: int}  $plan
     * @return array{0: int, 1: int} How many were given and taken away.
     */
    public function applyAutomaticAccess(array $plan): array
    {
        ControllerAccess::query()->whereKey($plan['remove']->modelKeys())->delete();

        $added = 0;
        foreach ($plan['add'] as $access) {
            // Manual Controller Access in the same place already covers it, and stays manual.
            if ($access['user']->controllerAccesses()->firstOrCreate(['fir_id' => $access['fir']?->id], ['origin' => ControllerAccessOrigin::Automatic])->wasRecentlyCreated) {
                $added++;
            }

            $access['user']->unsetRelation('controllerAccesses');
        }

        return [$added, $plan['remove']->count()];
    }

    /**
     * The feature in charge was switched off: what it gave becomes manual Controller Access for
     * Administrators to keep or remove, and the rule for Controller Ratings takes over again.
     */
    public function sourceSwitchedOff(): void
    {
        ControllerAccess::query()->where('origin', ControllerAccessOrigin::Automatic)->update(['origin' => ControllerAccessOrigin::Manual]);
    }

    /**
     * Give the user manual Controller Access, in the FIR or Hub-wide. Who may do so is decided by
     * ControllerAccessPolicy.
     *
     * @throws ValidationException when the user already has Controller Access there
     */
    public function giveManualAccess(User $user, ?Fir $fir): ControllerAccess
    {
        $access = $user->controllerAccesses()->firstOrCreate(['fir_id' => $fir?->id], ['origin' => ControllerAccessOrigin::Manual]);
        $user->unsetRelation('controllerAccesses');

        if (! $access->wasRecentlyCreated) {
            throw ValidationException::withMessages(['controller' => "{$user->name} already has Controller Access ".self::place($fir).'.']);
        }

        return $access;
    }

    /**
     * Take away manual Controller Access. Automatic Controller Access is for whatever gave it to
     * manage. Who may do so is decided by ControllerAccessPolicy.
     *
     * @throws ValidationException when it's automatic
     */
    public function takeAwayManualAccess(ControllerAccess $access): void
    {
        $access->loadMissing('user', 'fir');

        if ($access->origin === ControllerAccessOrigin::Automatic) {
            $source = $this->source()?->controllerAccessSourceName() ?? 'an Integration';

            throw ValidationException::withMessages(['controller' => "{$access->user->name} has automatic Controller Access ".self::place($access->fir)." from {$source}, so it can’t be removed here."]);
        }

        $access->delete();
        $access->user->unsetRelation('controllerAccesses');
    }

    /**
     * "Hub-wide" or "in EKDK", for messages.
     */
    public static function place(?Fir $fir): string
    {
        return $fir !== null ? "in {$fir->icao}" : 'Hub-wide';
    }

    /**
     * @param  Builder<User>  $query
     */
    private function whereRuleApplies(Builder $query): void
    {
        $query->whereRaw('upper(subdivision) = ?', [$this->subdivision()])->where('rating', '>=', ControllerRating::S1->value);
    }

    private function subdivision(): ?string
    {
        $subdivision = $this->identity->effective()['subdivision'];

        return $subdivision !== null ? strtoupper($subdivision) : null;
    }
}
