<?php

namespace App\Auth;

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Every rule for what an Account may do. It only checks, and never changes anything: giving and
 * taking away roles happens elsewhere.
 *
 * Callers normally ask through Laravel's gates and policies (`can`, `authorize`, `@can`), which
 * are defined on top of this. Administrators may do everything, everywhere.
 */
final class Authorization
{
    public function isAdministrator(User $user): bool
    {
        return $user->roles->contains(fn (Role $role) => Roles::isAdministrator($role) && $role->pivot->fir_id === null);
    }

    /**
     * Whether one of the user's roles grants the permission there.
     */
    public function holds(User $user, Permission $permission, Where $where): bool
    {
        if ($this->isAdministrator($user)) {
            return true;
        }

        return $this->rolesAt($user, $where)->contains(fn (Role $role) => $role->grants($permission));
    }

    /**
     * The permissions the user holds there, by name.
     *
     * @return Collection<int, string>
     */
    public function permissionsAt(User $user, Where $where): Collection
    {
        if ($this->isAdministrator($user)) {
            return collect(Permission::cases())->pluck('value');
        }

        return $this->rolesAt($user, $where)
            ->flatMap(fn (Role $role) => $role->permissions->pluck('value'))
            ->unique()
            ->values();
    }

    /**
     * The FIRs (by id) where the user holds any of the permissions, or null when they hold one
     * Hub-wide, which covers every FIR.
     *
     * @return list<int>|null
     */
    public function firsWhere(User $user, Permission ...$permissions): ?array
    {
        foreach ($permissions as $permission) {
            if ($this->holds($user, $permission, Where::hub())) {
                return null;
            }
        }

        return $user->roles
            ->filter(fn (Role $role) => $role->pivot->fir_id !== null
                && collect($permissions)->contains(fn (Permission $permission) => $role->grants($permission)))
            ->map(fn (Role $role) => (int) $role->pivot->fir_id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Whether the user may give and take away roles there. Managing users Hub-wide covers every FIR.
     */
    public function managesUsers(User $user, Where $where): bool
    {
        return $this->holds($user, Permission::ManageUsers, $where);
    }

    /**
     * Whether the permissions allow no more than the user can do there.
     *
     * @param  iterable<string>  $permissions
     */
    public function within(User $user, iterable $permissions, Where $where): bool
    {
        return collect($permissions)->diff($this->permissionsAt($user, $where))->isEmpty();
    }

    /**
     * The user's roles that count there.
     *
     * @return Collection<int, Role>
     */
    private function rolesAt(User $user, Where $where): Collection
    {
        return $user->roles->filter(fn (Role $role) => $where->covers($role->pivot->fir_id));
    }
}
