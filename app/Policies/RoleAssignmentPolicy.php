<?php

namespace App\Policies;

use App\Models\Fir;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Services\Auth\Authorization;
use App\Services\Auth\Roles;
use App\Services\Auth\Where;
use Illuminate\Auth\Access\Response;

/**
 * Who may give and take away a Role, Hub-wide or in one FIR. They must manage users there, and
 * the Role must allow no more than they can do there, so managing users never becomes a way to
 * gain Permissions. Administrator also runs the Hub's configuration, which no Permission covers,
 * so only Administrators may give or take it away.
 *
 * Administrators pass every check before these run (see AppServiceProvider). Rules that hold
 * even for them (Administrator is Hub-wide only, the Hub keeps one) live in RoleAssignments.
 */
class RoleAssignmentPolicy
{
    public function __construct(private Authorization $authorization) {}

    /**
     * Give the Role in the FIR, or Hub-wide without one.
     */
    public function create(User $user, Role $role, ?Fir $fir = null): Response
    {
        return $this->mayGiveOrTakeAway($user, $role, $fir);
    }

    /**
     * Take the Role away where the assignment holds it.
     */
    public function delete(User $user, RoleAssignment $roleAssignment): Response
    {
        return $this->mayGiveOrTakeAway($user, $roleAssignment->role, $roleAssignment->fir);
    }

    private function mayGiveOrTakeAway(User $user, Role $role, ?Fir $fir): Response
    {
        if (Roles::isAdministrator($role)) {
            return Response::deny('Only Administrators can give or take away Administrator.');
        }

        $where = Where::at($fir);

        if (! $this->authorization->managesUsers($user, $where)) {
            $message = $fir !== null
                ? 'You can only give or take away roles in FIRs where you manage users.'
                : 'You can only give or take away roles across the hub if you manage users across the hub.';

            return Response::deny($message);
        }

        if (! $this->authorization->within($user, $role->permissions->pluck('value'), $where)) {
            return Response::deny("You can’t give or take away {$role->name}, because it allows more than you can do yourself.");
        }

        return Response::allow();
    }
}
