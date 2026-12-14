<?php

namespace App\Policies;

use App\Models\ControllerGrant;
use App\Models\Fir;
use App\Models\User;
use App\Services\Auth\Authorization;
use App\Services\Auth\Where;
use Illuminate\Auth\Access\Response;

/**
 * Who may make someone a Controller by hand, Hub-wide or in one FIR, and take that Controller
 * Grant away: someone who manages users there.
 *
 * Administrators pass every check before these run (see AppServiceProvider). Rules that hold
 * even for them (a grant is held once in each place, a Controller Source's grants are the
 * source's to manage) live in App\Services\Auth\Controllers.
 */
class ControllerGrantPolicy
{
    public function __construct(private Authorization $authorization) {}

    /**
     * Make someone a Controller by hand in the FIR, or Hub-wide without one.
     */
    public function create(User $user, ?Fir $fir = null): Response
    {
        return $this->mayGiveOrTakeAway($user, $fir);
    }

    /**
     * Take the grant away where it applies.
     */
    public function delete(User $user, ControllerGrant $controllerGrant): Response
    {
        return $this->mayGiveOrTakeAway($user, $controllerGrant->fir);
    }

    private function mayGiveOrTakeAway(User $user, ?Fir $fir): Response
    {
        if ($this->authorization->managesUsers($user, Where::at($fir))) {
            return Response::allow();
        }

        return Response::deny($fir !== null
            ? 'You can only make someone a Controller, or take that away, in FIRs where you manage users.'
            : 'You can only make someone a Controller Hub-wide, or take that away, if you manage users across the hub.');
    }
}
