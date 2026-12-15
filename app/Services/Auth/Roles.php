<?php

namespace App\Services\Auth;

use App\Enums\Permission;
use App\Models\ControllerAccess;
use App\Models\Fir;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The roles the hub ships with. Who may hand out which role is decided by RoleAssignmentPolicy.
 *
 * Built-in roles can't be renamed or deleted. Administrator holds every permission by rule,
 * whatever its stored permissions say, and applies Hub-wide. Someone holding no role at
 * all is a Pilot.
 */
class Roles
{
    public const string Administrator = 'Administrator';

    public const string EventStaff = 'Event Staff';

    public const string VaccStaff = 'vACC Staff';

    /** Not a role: how being a Controller is shown beside someone's roles (see Controllers). */
    public const string ControllerLabel = 'Controller';

    /** Not a role: what someone without any role is shown as. */
    public const string Pilot = 'Pilot';

    /**
     * The roles every Hub has, created by the roles migration. Administrator holds everything by
     * rule and stores no permissions; the others start out with a few, which Administrators can
     * change.
     *
     * @var list<string>
     */
    private const array BuiltIn = [self::Administrator, self::EventStaff, self::VaccStaff];

    public static function isAdministrator(Role $role): bool
    {
        return $role->name === self::Administrator;
    }

    /**
     * Whether the role may only be given Hub-wide, never in a single FIR: Administrator always
     * applies Hub-wide. Ask this rather than isAdministrator when deciding where a role
     * can be given.
     */
    public static function isHubWideOnly(Role $role): bool
    {
        return self::isAdministrator($role);
    }

    public static function isBuiltIn(Role $role): bool
    {
        return in_array($role->name, self::BuiltIn, true);
    }

    /**
     * The permissions a role grants: every one for Administrator, otherwise those it stores.
     *
     * @return Collection<int, Permission>
     */
    public static function permissionsOf(Role $role): Collection
    {
        return self::isAdministrator($role) ? collect(Permission::cases()) : $role->permissions->values();
    }

    /**
     * Labels for the permissions a role grants.
     *
     * @return list<string>
     */
    public static function permissionLabels(Role $role): array
    {
        return self::permissionsOf($role)->map(fn (Permission $permission) => $permission->label())->values()->all();
    }

    /**
     * What the user holds, e.g. "Administrator" or "Event Staff · EKDK" for a role held in one
     * FIR, and their Controller Access ("Controller", "Controller · EKDK"), or just "Pilot"
     * when they're neither.
     *
     * @return Collection<int, string>
     */
    public static function labelsFor(User $user): Collection
    {
        $user->loadMissing('roleAssignments.role', 'roleAssignments.fir', 'controllerAccesses.fir');

        $controller = $user->controllerAccesses->toBase()
            ->map(fn (ControllerAccess $access) => $access->fir ? self::ControllerLabel." · {$access->fir->icao}" : self::ControllerLabel)
            ->when(app(Controllers::class)->ruleApplies($user), fn (Collection $labels) => $labels->push(self::ControllerLabel));

        $labels = $user->roleAssignments->toBase()
            ->map(fn (RoleAssignment $assignment) => self::label($assignment->role, $assignment->fir))
            ->merge($controller)
            ->unique()
            ->sort()
            ->values();

        return $labels->isEmpty() ? collect([self::Pilot]) : $labels;
    }

    /**
     * A role as held Hub-wide ("Event Staff") or in one FIR ("Event Staff · EKDK").
     */
    public static function label(Role $role, ?Fir $fir): string
    {
        return $fir ? "{$role->name} · {$fir->icao}" : $role->name;
    }
}
