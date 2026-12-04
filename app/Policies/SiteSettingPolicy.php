<?php

namespace App\Policies;

use App\Models\User;

/**
 * Who may change the site settings: the vACC's details, its logo and its theme. Only
 * Administrators may, and they pass every check before these run (see AppServiceProvider).
 * Every method returns false on purpose (see ADR 0002).
 *
 * The settings are one installation-wide form rather than records, so the check is on the class.
 */
class SiteSettingPolicy
{
    /**
     * Open and save the site settings. Only Administrators may.
     */
    public function update(User $user): bool
    {
        return false;
    }
}
