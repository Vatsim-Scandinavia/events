<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RunSync;
use App\Models\IntegrationSetting;
use App\Services\Integrations\Integrations;
use App\Services\Integrations\Syncable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Administrators asking a feature of an Integration to sync now, instead of waiting for its
 * schedule.
 */
class SyncIntegrationFeatureController extends Controller
{
    public function __invoke(string $integration, string $feature, Integrations $integrations): RedirectResponse
    {
        Gate::authorize('update', IntegrationSetting::class);

        $integration = $integrations->find($integration) ?? abort(404);
        $syncing = $integration->feature($feature);

        abort_unless($syncing instanceof Syncable, 404);

        if (! $integrations->isOn($integration, $syncing)) {
            throw ValidationException::withMessages(['sync' => "Switch {$syncing->name()} on first."]);
        }

        RunSync::dispatch($integration->key(), $syncing->key());

        Inertia::flash('success', "{$syncing->name()} will sync in a moment.");

        return back();
    }
}
