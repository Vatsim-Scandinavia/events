<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ControllerAccessOrigin;
use App\Http\Controllers\Controller;
use App\Models\ControllerAccess;
use App\Models\Fir;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Services\Auth\Authorization;
use App\Services\Auth\Controllers;
use App\Services\Auth\Roles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lists everyone who has signed in to the hub, and shows the roles each person holds Hub-wide or in
 * a single FIR. Roles are given and taken away by RoleAssignmentsController.
 */
class UsersController extends Controller
{
    /**
     * Searching ignores case on every database. PostgreSQL's like doesn't, and won't compare the
     * numeric CID with text, so it uses ilike and a cast instead.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        $search = trim((string) $request->query('search', ''));
        $canViewEmail = $request->user()->can('viewEmail', User::class);
        $role = $request->integer('role') ?: null;
        $fir = $request->integer('fir') ?: null;

        $postgres = User::query()->getConnection()->getDriverName() === 'pgsql';
        $like = $postgres ? 'ilike' : 'like';
        $cid = $postgres ? 'users.id::text' : 'users.id';

        $users = User::query()
            ->with('roleAssignments.role', 'roleAssignments.fir')
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw("name {$like} ? escape '!'", ["%{$this->literal($search)}%"])
                // Only those who can see email addresses can search by them.
                ->when($canViewEmail, fn ($query) => $query->orWhereRaw("email {$like} ? escape '!'", ["%{$this->literal($search)}%"]))
                ->orWhereRaw("{$cid} like ? escape '!'", ["{$this->literal($search)}%"])))
            // Both filters have to match the same assignment: Event Staff *in* EKDK.
            ->when($role || $fir, fn ($query) => $query->whereHas('roleAssignments', fn (Builder $query) => $query
                ->when($role, fn ($query) => $query->where('role_id', $role))
                ->when($fir, fn ($query) => $query->where('fir_id', $fir))))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (User $user) => $this->summary($user, $canViewEmail));

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'filters' => ['search' => $search, 'role' => $role, 'fir' => $fir],
            'roles' => Role::query()->orderBy('name')->get(['id', 'name']),
            'firs' => Fir::query()->orderBy('icao')->get(['id', 'icao', 'name']),
            'canViewEmail' => $canViewEmail,
        ]);
    }

    public function edit(Request $request, User $user, Authorization $authorization, Controllers $controllers): Response
    {
        Gate::authorize('view', $user);

        $everyFir = Fir::query()->orderBy('icao')->get(['id', 'icao', 'name']);
        $roles = Role::query()->orderBy('name')->get()->map(fn (Role $role) => [
            'id' => $role->id,
            'name' => $role->name,
            'permissions' => Roles::permissionLabels($role),
            'grantableIn' => $this->placesToGive($request->user(), $role, $everyFir),
            'hubWideOnly' => Roles::isHubWideOnly($role),
        ]);
        $controller = $this->controller($request->user(), $user, $everyFir, $authorization, $controllers);
        $firs = $this->firsOffered($everyFir, $roles->pluck('grantableIn')->push($controller['grantableIn']));

        return Inertia::render('Admin/Users/Edit', [
            'user' => $this->summary($user, $request->user()->can('viewEmail', User::class)),
            // Roles held Hub-wide first, then those held in one FIR.
            'assignments' => $user->roleAssignments()->with('role', 'fir')->get()
                ->sortBy(fn (RoleAssignment $assignment) => [$assignment->fir_id === null ? 0 : 1, $assignment->role->name, $assignment->fir?->icao])
                ->map(fn (RoleAssignment $assignment) => [
                    'id' => $assignment->id,
                    'role' => $assignment->role->name,
                    'fir' => $assignment->fir ? ['icao' => $assignment->fir->icao, 'name' => $assignment->fir->name] : null,
                    'canRemove' => $request->user()->can('delete', $assignment),
                ])
                ->values(),
            'roles' => $roles,
            'firs' => $firs,
            'controller' => $controller,
        ]);
    }

    /**
     * The FIRs the signed-in user may give a Role or make someone a Controller in, out of every
     * place the policies offered. Hub-wide (null) isn't a FIR, so it's left out.
     *
     * @param  Collection<int, Fir>  $everyFir
     * @param  Collection<int, list<int|null>>  $offeredPlaces  Each offer's places, from placesToGive and placesToMakeController.
     * @return Collection<int, Fir>
     */
    private function firsOffered(Collection $everyFir, Collection $offeredPlaces): Collection
    {
        $firIds = $offeredPlaces->flatten()->reject(fn (?int $place) => $place === null)->unique();

        return $everyFir->filter(fn (Fir $fir) => $firIds->contains($fir->id))->values();
    }

    /**
     * Where the RoleAssignment policy lets the signed-in user give the Role: Hub-wide (null), then
     * the FIRs (by id), in that order. A Hub-wide-only Role is offered only Hub-wide (see Roles).
     *
     * @param  User  $actor  The signed-in user.
     * @param  Role  $role  The Role to give.
     * @param  Collection<int, Fir>  $firs
     * @return list<int|null>
     */
    private function placesToGive(User $actor, Role $role, Collection $firs): array
    {
        $places = Roles::isHubWideOnly($role) ? [null] : [null, ...$firs->all()];

        return collect($places)
            ->filter(fn (?Fir $fir) => $actor->can('create', [RoleAssignment::class, $role, $fir]))
            ->map(fn (?Fir $fir) => $fir?->id)
            ->values()
            ->all();
    }

    /**
     * Where the user has Controller Access, where the signed-in user may give it manually, and
     * which manual Controller Access they may take away. Automatic Controller Access is never
     * removed here. Whether they're an Administrator only shows a badge, so it uses Authorization's
     * one definition rather than the gate.
     *
     * @param  User  $actor  The signed-in user.
     * @param  User  $user  The user whose page it is.
     * @param  Collection<int, Fir>  $firs
     * @return array<string, mixed>
     */
    private function controller(User $actor, User $user, Collection $firs, Authorization $authorization, Controllers $controllers): array
    {
        $source = $controllers->source();

        return [
            'administrator' => $authorization->isAdministrator($user),
            'byRule' => $controllers->ruleApplies($user),
            'ruleInCharge' => $controllers->ruleIsInCharge(),
            'source' => $source?->controllerAccessSourceName(),
            // Hub-wide first, then by FIR.
            'access' => $user->controllerAccesses()->with('fir')->get()
                ->sortBy(fn (ControllerAccess $access) => $access->fir?->icao ?? '')
                ->map(fn (ControllerAccess $access) => [
                    'id' => $access->id,
                    'fir' => $access->fir ? ['icao' => $access->fir->icao, 'name' => $access->fir->name] : null,
                    'automatic' => $access->origin === ControllerAccessOrigin::Automatic,
                    'canRemove' => $access->origin === ControllerAccessOrigin::Manual && $actor->can('delete', $access),
                ])
                ->values(),
            'grantableIn' => $this->placesToMakeController($actor, $firs),
        ];
    }

    /**
     * Where the ControllerAccess policy lets the signed-in user give someone manual Controller
     * Access: Hub-wide (null), then the FIRs (by id), in that order.
     *
     * @param  User  $actor  The signed-in user.
     * @param  Collection<int, Fir>  $firs
     * @return list<int|null>
     */
    private function placesToMakeController(User $actor, Collection $firs): array
    {
        return collect([null, ...$firs->all()])
            ->filter(fn (?Fir $fir) => $actor->can('create', [ControllerAccess::class, $fir]))
            ->map(fn (?Fir $fir) => $fir?->id)
            ->values()
            ->all();
    }

    /**
     * Email addresses are only sent to those the User policy lets see them; others see name, CID and roles.
     *
     * @return array<string, mixed>
     */
    private function summary(User $user, bool $canViewEmail): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            ...($canViewEmail ? ['email' => $user->email] : []),
            'cid' => $user->id,
            'rating' => $user->rating?->label(),
            'roles' => Roles::labelsFor($user),
            'joinedAt' => $user->created_at?->toDateString(),
        ];
    }

    /**
     * The search term for a LIKE pattern, matching % and _ as typed rather than as wildcards.
     */
    private function literal(string $search): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
    }
}
