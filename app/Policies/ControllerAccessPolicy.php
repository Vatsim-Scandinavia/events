<?php

namespace App\Policies;

use App\Models\ControllerAccess;
use App\Models\Fir;
use App\Models\User;
use App\Services\Auth\Authorization;
use App\Services\Auth\Where;
use Illuminate\Auth\Access\Response;

/**
 * Who may give someone manual Controller Access, Hub-wide or in one FIR, and take it away: someone
 * who manages users there.
 *
 * Administrators pass every check before these run (see AppServiceProvider). Rules that hold even
 * for them (Controller Access is held once in each place, and automatic Controller Access isn't
 * managed by hand) live in App\Services\Auth\Controllers.
 */
class ControllerAccessPolicy
{
    public function __construct(private Authorization $authorization) {}

    /**
     * Give someone manual Controller Access in the FIR, or Hub-wide without one.
     */
    public function create(User $user, ?Fir $fir = null): Response
    {
        return $this->mayGiveOrTakeAway($user, $fir);
    }

    /**
     * Take the Controller Access away where it applies.
     */
    public function delete(User $user, ControllerAccess $controllerAccess): Response
    {
        return $this->mayGiveOrTakeAway($user, $controllerAccess->fir);
    }

    private function mayGiveOrTakeAway(User $user, ?Fir $fir): Response
    {
        if ($this->authorization->managesUsers($user, Where::at($fir))) {
            return Response::allow();
        }

        return Response::deny($fir !== null
            ? 'You can only give or take away Controller Access in FIRs where you manage users.'
            : 'You can only give or take away Hub-wide Controller Access if you manage users Hub-wide.');
    }
}
