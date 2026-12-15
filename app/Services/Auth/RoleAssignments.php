<?php

namespace App\Services\Auth;

use App\Models\Fir;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Giving and taking away roles, Hub-wide or in a single FIR. Every write to role assignments
 * goes through here, so the rules that hold for everyone, Administrators included, hold however
 * a role is given: Administrator only ever applies Hub-wide, a role is held once in each place,
 * and the Hub always keeps at least one Administrator.
 *
 * Who may give or take away a role is decided by RoleAssignmentPolicy, before calling this.
 */
class RoleAssignments
{
    /**
     * Give the user a role Hub-wide, or only in the given FIR.
     *
     * @throws ValidationException when a Hub-wide-only role is given in a single FIR, or the user
     *                             holds the role there already
     */
    public function give(User $user, Role|string $role, ?Fir $fir = null): RoleAssignment
    {
        $role = $role instanceof Role ? $role : Role::findByName($role);

        if ($fir !== null && Roles::isHubWideOnly($role)) {
            throw ValidationException::withMessages(['roles' => "{$role->name} always applies Hub-wide."]);
        }

        $assignment = $user->roleAssignments()->firstOrCreate(['role_id' => $role->id, 'fir_id' => $fir?->id]);
        $user->unsetRelation('roles');

        // Held already, including when someone else gave it a moment ago: the database keeps one copy.
        if (! $assignment->wasRecentlyCreated) {
            throw ValidationException::withMessages(['roles' => "{$user->name} already has ".Roles::label($role, $fir).'.']);
        }

        return $assignment;
    }

    /**
     * Take a role away.
     *
     * @throws ValidationException when it would leave the Hub without an Administrator
     */
    public function remove(RoleAssignment $assignment): void
    {
        // Loaded before the delete, so whoever reports it needs nothing more from the database.
        $assignment->loadMissing('role', 'fir', 'user');

        DB::transaction(function () use ($assignment) {
            // Two Administrators removing each other at once must not both pass the check below.
            $this->administratorAssignments()->lockForUpdate()->get();

            $assignment->delete();

            // Rolled back with the transaction, so the Hub is never left without an Administrator.
            if (Roles::isAdministrator($assignment->role) && ! $this->administratorAssignments()->exists()) {
                throw ValidationException::withMessages([
                    'roles' => 'The hub needs at least one Administrator, so this person has to stay one.',
                ]);
            }
        });

        $assignment->user->unsetRelation('roles');
    }

    /**
     * @return Builder<RoleAssignment>
     */
    private function administratorAssignments(): Builder
    {
        return RoleAssignment::query()->whereNull('fir_id')->whereRelation('role', 'name', Roles::Administrator);
    }
}
