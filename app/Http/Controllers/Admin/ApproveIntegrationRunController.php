<?php

namespace App\Http\Controllers\Admin;

use App\Enums\IntegrationRunStatus;
use App\Http\Controllers\Controller;
use App\Jobs\RunSync;
use App\Models\IntegrationRun;
use App\Models\IntegrationSetting;
use App\Services\Integrations\Integrations;
use App\Services\Integrations\Syncable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Administrators letting a held run's changes through, by running its sync again with the removal
 * limit lifted once. The new run records who approved it.
 */
class ApproveIntegrationRunController extends Controller
{
    public function __invoke(Request $request, string $integration, IntegrationRun $run, Integrations $integrations): RedirectResponse
    {
        Gate::authorize('update', IntegrationSetting::class);

        $integration = $integrations->find($integration) ?? abort(404);
        $feature = $integration->feature($run->feature);

        abort_unless($run->integration === $integration->key() && $feature instanceof Syncable, 404);

        if ($run->status !== IntegrationRunStatus::Held) {
            throw ValidationException::withMessages(['run' => 'Only held runs can be approved.']);
        }

        if (! $integrations->isOn($integration, $feature)) {
            throw ValidationException::withMessages(['run' => "Switch {$feature->name()} on first."]);
        }

        $run->update(['status' => IntegrationRunStatus::Approved, 'approved_by' => $request->user()->id]);
        RunSync::dispatch($integration->key(), $feature->key(), $request->user()->id);

        Inertia::flash('success', "{$feature->name()} will sync in a moment, with your approval.");

        return back();
    }
}
