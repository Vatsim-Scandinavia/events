<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Fir;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Services\Auth\RoleAssignments;
use App\Services\Auth\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Gives someone a role, across the hub or in one FIR, or takes one away, one at a time.
 *
 * Who may give or take away which role where is decided by RoleAssignmentPolicy, and refused
 * with a 403. The rules that hold for everyone (Administrator is Hub-wide only, a role is held
 * once in each place, the hub keeps an Administrator) are form errors from RoleAssignments.
 */
class RoleAssignmentsController extends Controller
{
    public function __construct(private RoleAssignments $roleAssignments) {}

    public function store(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')],
            'fir_id' => ['nullable', 'integer', Rule::exists('firs', 'id')],
        ], [
            'role_id.*' => 'Pick a role.',
            'fir_id.*' => 'Pick where the role applies.',
        ]);

        $role = Role::query()->findOrFail($validated['role_id']);
        $fir = isset($validated['fir_id']) ? Fir::query()->findOrFail($validated['fir_id']) : null;

        Gate::authorize('create', [RoleAssignment::class, $role, $fir]);

        $this->roleAssignments->give($user, $role, $fir);

        Inertia::flash('success', "{$user->name} now has ".Roles::label($role, $fir).'.');

        return redirect("/admin/users/{$user->id}");
    }

    public function destroy(User $user, RoleAssignment $roleAssignment): RedirectResponse
    {
        Gate::authorize('delete', $roleAssignment);

        $this->roleAssignments->remove($roleAssignment);

        Inertia::flash('success', "{$user->name} no longer has ".Roles::label($roleAssignment->role, $roleAssignment->fir).'.');

        return redirect("/admin/users/{$user->id}");
    }
}
