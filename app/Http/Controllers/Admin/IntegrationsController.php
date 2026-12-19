<?php

namespace App\Http\Controllers\Admin;

use App\Enums\IntegrationRunStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\IntegrationSettingsRequest;
use App\Models\IntegrationRun;
use App\Models\IntegrationSetting;
use App\Services\Auth\ControllerAccessSource;
use App\Services\DisplayTime;
use App\Services\Integrations\Feature;
use App\Services\Integrations\Integration;
use App\Services\Integrations\Integrations;
use App\Services\Integrations\Setting;
use App\Services\Integrations\Syncable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lets Administrators switch Integrations and their features on, set them up, and watch their
 * syncs (see IntegrationSettingPolicy).
 *
 * An Integration can only be switched on once its connection test passes. Secrets are never
 * sent back to the page: it only learns whether one is set.
 */
class IntegrationsController extends Controller
{
    /** How many recent runs the page shows. */
    private const int RecentRuns = 20;

    public function index(Integrations $integrations, DisplayTime $time): Response
    {
        Gate::authorize('viewAny', IntegrationSetting::class);

        return Inertia::render('Admin/Integrations/Index', [
            'integrations' => $integrations->all()->values()->map(function (Integration $integration) use ($integrations, $time) {
                $lastRun = IntegrationRun::query()->where('integration', $integration->key())->latest('started_at')->latest('id')->first();

                return [
                    'key' => $integration->key(),
                    'name' => $integration->name(),
                    'description' => $integration->description(),
                    'enabled' => $integrations->isEnabled($integration),
                    'features' => collect($integration->features())
                        ->filter(fn (Feature $feature) => $integrations->isOn($integration, $feature))
                        ->map(fn (Feature $feature) => $feature->name())
                        ->values(),
                    'lastRun' => $lastRun ? ['status' => $lastRun->status, 'startedAt' => $time->moment($lastRun->started_at)] : null,
                    'held' => IntegrationRun::query()->where('integration', $integration->key())->where('status', IntegrationRunStatus::Held)->count(),
                ];
            }),
        ]);
    }

    public function edit(string $integration, Integrations $integrations, DisplayTime $time): Response
    {
        Gate::authorize('view', IntegrationSetting::class);

        $integration = $this->find($integration, $integrations);
        $locked = $integrations->locked($integration);
        $configuration = $integrations->configuration($integration);
        $features = collect($integration->features())->keyBy(fn (Feature $feature) => $feature->key());

        return Inertia::render('Admin/Integrations/Edit', [
            'integration' => [
                'key' => $integration->key(),
                'name' => $integration->name(),
                'description' => $integration->description(),
                'enabled' => $integrations->isEnabled($integration),
                'syncs' => $integration->syncs(),
                'removalLimit' => $integrations->removalLimit($integration),
                'settings' => collect($integration->settings())->map(fn (Setting $setting) => [
                    'key' => $setting->key,
                    'label' => $setting->label,
                    'description' => $setting->description,
                    'secret' => $setting->secret,
                    'required' => $setting->required,
                    'multiline' => $setting->multiline,
                    'value' => $setting->secret ? null : $configuration->get($setting->key),
                    'isSet' => filled($configuration->get($setting->key)),
                    'lockedBy' => $locked[$setting->key] ?? null,
                ]),
                'features' => $features->values()->map(fn (Feature $feature) => [
                    'key' => $feature->key(),
                    'name' => $feature->name(),
                    'description' => $feature->description(),
                    'enabled' => in_array($feature->key(), $integrations->savedFeatures($integration), true),
                    'on' => $integrations->isOn($integration, $feature),
                    'syncs' => $feature instanceof Syncable,
                    'controllerAccessSource' => $feature instanceof ControllerAccessSource,
                    'needsAttention' => $integrations->isOn($integration, $feature) ? $feature->needsAttention() : [],
                ]),
            ],
            'runs' => IntegrationRun::query()
                ->with('approver')
                ->where('integration', $integration->key())
                ->latest('started_at')
                ->latest('id')
                ->limit(self::RecentRuns)
                ->get()
                ->map(fn (IntegrationRun $run) => [
                    'id' => $run->id,
                    'feature' => $features->get($run->feature)?->name() ?? $run->feature,
                    'status' => $run->status,
                    'added' => $run->added,
                    'updated' => $run->updated,
                    'removed' => $run->removed,
                    'message' => $run->message,
                    'warnings' => $run->warnings ?? [],
                    'approvedBy' => $run->approver?->name,
                    'startedAt' => $time->moment($run->started_at),
                    'canApprove' => $run->status === IntegrationRunStatus::Held && $features->has($run->feature)
                        && $integrations->isOn($integration, $features->get($run->feature)),
                ]),
        ]);
    }

    public function update(IntegrationSettingsRequest $request, Integrations $integrations): RedirectResponse
    {
        $integration = $request->integration();

        $integrations->change(
            $integration,
            enabled: $request->boolean('enabled'),
            features: $request->features(),
            settings: $request->settings(),
            removalLimit: $request->removalLimit(),
        );

        Inertia::flash('success', "{$integration->name()} is saved.");

        return redirect("/admin/integrations/{$integration->key()}");
    }

    private function find(string $key, Integrations $integrations): Integration
    {
        return $integrations->find($key) ?? abort(404);
    }
}
