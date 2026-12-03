<?php

namespace App\Policies;

use App\Models\User;

/**
 * Who may manage Integrations. Only Administrators may, and they pass every check before these
 * run (see AppServiceProvider). Every method returns false on purpose (see ADR 0002).
 *
 * Integrations are found by key rather than by record, so every check is on the class.
 */
class IntegrationSettingPolicy
{
    /**
     * List the Integrations. Only Administrators may.
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Open one Integration's setup and recent runs. Only Administrators may.
     */
    public function view(User $user): bool
    {
        return false;
    }

    /**
     * Set an Integration up, test its connection, sync it now or approve a held run. Only
     * Administrators may.
     */
    public function update(User $user): bool
    {
        return false;
    }
}
