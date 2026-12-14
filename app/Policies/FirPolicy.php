<?php

namespace App\Policies;

use App\Models\Fir;
use App\Models\User;

/**
 * Who may manage FIRs. Only Administrators may, and they pass every check before these run
 * (see AppServiceProvider). Every method returns false on purpose (see ADR 0002).
 *
 * A FIR that still owns events can't be deleted whoever asks: that is a rule about the data,
 * enforced in the FirsController, not here.
 */
class FirPolicy
{
    /**
     * List the FIRs. Only Administrators may.
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Add a FIR. Only Administrators may.
     */
    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Change a FIR's ICAO code or name. Only Administrators may.
     */
    public function update(User $user, Fir $fir): bool
    {
        return false;
    }

    /**
     * Delete a FIR. Only Administrators may.
     */
    public function delete(User $user, Fir $fir): bool
    {
        return false;
    }
}
