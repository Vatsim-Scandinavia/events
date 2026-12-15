<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ControllerGrant;
use App\Models\Fir;
use App\Models\User;
use App\Services\Auth\Controllers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Gives someone manual Controller Access, Hub-wide or in one FIR, or takes it away: for visiting
 * controllers, say.
 *
 * Who may do so where is decided by ControllerGrantPolicy, and refused with a 403. The rules that
 * hold for everyone (Controller Access is held once in each place, and automatic Controller Access
 * isn't managed by hand) are form errors from App\Services\Auth\Controllers.
 */
class ControllerGrantsController extends Controller
{
    public function __construct(private Controllers $controllers) {}

    public function store(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'fir_id' => ['nullable', 'integer', Rule::exists('firs', 'id')],
        ], [
            'fir_id.*' => 'Pick where they have Controller Access.',
        ]);

        $fir = isset($validated['fir_id']) ? Fir::query()->findOrFail($validated['fir_id']) : null;

        Gate::authorize('create', [ControllerGrant::class, $fir]);

        $this->controllers->grantByHand($user, $fir);

        Inertia::flash('success', "{$user->name} now has manual Controller Access ".Controllers::place($fir).'.');

        return redirect("/admin/users/{$user->id}");
    }

    public function destroy(User $user, ControllerGrant $controllerGrant): RedirectResponse
    {
        Gate::authorize('delete', $controllerGrant);

        $this->controllers->revokeHandGrant($controllerGrant);

        Inertia::flash('success', "{$user->name} no longer has manual Controller Access ".Controllers::place($controllerGrant->fir).'.');

        return redirect("/admin/users/{$user->id}");
    }
}
