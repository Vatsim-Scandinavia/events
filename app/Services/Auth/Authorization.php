<?php

namespace App\Services\Auth;

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Every rule for what an Account may do. It only checks, and never changes anything: giving and
 * taking away roles happens elsewhere.
 *
 * Callers normally ask through Laravel's gates and policies (`can`, `authorize`, `@can`), which
 * are defined on top of this. Administrators may do everything, everywhere, but the checks here
 * don't know that: Gate::before lets them through every ability (see AppServiceProvider), so
 * asking anything here other than through the gate leaves them out. Queries can't ask the gate
 * row by row, so the query helpers count them themselves: firsWhere for the list filters, and
 * whereAdministrator for Controllers' who-may-staff queries.
 */
class Authorization
{
    /**
     * Whether the user holds Administrator, which only ever applies Hub-wide. The one definition
     * of an Administrator: checks recognise them through Gate::before, never by calling this.
     */
    public function isAdministrator(User $user): bool
    {
        return $user->roles->contains(fn (Role $role) => Roles::isAdministrator($role) && $role->pivot->fir_id === null);
    }

    /**
     * Narrow a query of users to Administrators, by the same definition as isAdministrator, for
     * queries that can't ask the gate.
     *
     * @param  Builder<User>  $query
     */
    public function whereAdministrator(Builder $query): void
    {
        $query->whereHas('roles', fn (Builder $roles) => $roles->where('name', Roles::Administrator)->whereNull('role_assignments.fir_id'));
    }

    /**
     * Whether one of the user's roles grants the permission there.
     */
    public function holds(User $user, Permission $permission, Where $where): bool
    {
        return $this->rolesAt($user, $where)->contains(fn (Role $role) => $role->grants($permission));
    }

    /**
     * The permissions the user holds there, by name.
     *
     * @return Collection<int, string>
     */
    public function permissionsAt(User $user, Where $where): Collection
    {
        return $this->rolesAt($user, $where)
            ->flatMap(fn (Role $role) => $role->permissions->pluck('value'))
            ->unique()
            ->values();
    }

    /**
     * The FIRs (by id) where the user holds any of the permissions, or null when they hold one
     * Hub-wide, which covers every FIR.
     *
     * List filters use this as a query, so Gate::before never runs for it: it counts an
     * Administrator as covering every FIR itself, to agree with the policies.
     *
     * @return list<int>|null
     */
    public function firsWhere(User $user, Permission ...$permissions): ?array
    {
        if ($this->isAdministrator($user)) {
            return null;
        }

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
