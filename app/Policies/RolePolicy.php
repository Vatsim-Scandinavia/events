<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

/**
 * Who may manage Roles. Roles are shared by every FIR, so only Administrators may, and they
 * pass every check before these run (see AppServiceProvider). Every method returns false on
 * purpose (see ADR 0002).
 *
 * Built-in Roles keep their names and Administrator keeps every permission whoever asks: those
 * are rules about the data, enforced in the RolesController, not here.
 */
class RolePolicy
{
    /**
     * List the Roles. Only Administrators may.
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Create a Role. Only Administrators may.
     */
    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Rename a Role or change its permissions. Only Administrators may.
     */
    public function update(User $user, Role $role): bool
    {
        return false;
    }

    /**
     * Delete a Role. Only Administrators may.
     */
    public function delete(User $user, Role $role): bool
    {
        return false;
    }
}
