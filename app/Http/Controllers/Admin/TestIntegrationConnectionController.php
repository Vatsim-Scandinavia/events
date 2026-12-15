<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ConnectionFailed;
use App\Http\Controllers\Controller;
use App\Models\IntegrationSetting;
use App\Services\Integrations\Integrations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Administrators checking that the Hub can connect to an Integration with its saved setup.
 */
class TestIntegrationConnectionController extends Controller
{
    public function __invoke(string $integration, Integrations $integrations): RedirectResponse
    {
        Gate::authorize('update', IntegrationSetting::class);

        $integration = $integrations->find($integration) ?? abort(404);

        try {
            $integration->testConnection($integrations->configuration($integration));
        } catch (ConnectionFailed $exception) {
            throw ValidationException::withMessages(['connection' => "Couldn’t connect: {$exception->getMessage()}"]);
        }

        Inertia::flash('success', "Connected to {$integration->name()}.");

        return back();
    }
}
