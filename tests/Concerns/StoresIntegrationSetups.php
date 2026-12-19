<?php

namespace Tests\Concerns;

use App\Models\IntegrationSetting;

/**
 * Stores how an Integration is set up, straight in its table, for tests about what its features
 * do once set up. Nothing a save checks or sets off runs: no connection test, no switch-off hooks
 * and no first sync, so it can also store setups a save would refuse, such as ones from before a
 * rule existed. Tests about switching features on and off go through Integrations::change().
 */
trait StoresIntegrationSetups
{
    /**
     * @param  list<string>  $features
     * @param  array<string, mixed>  $settings
     */
    protected function storeIntegrationSetup(string $integration, array $features, array $settings = [], bool $enabled = true, int $removalLimit = 25): void
    {
        IntegrationSetting::query()->updateOrCreate(['key' => $integration], [
            'enabled' => $enabled,
            'features' => $features,
            'settings' => $settings,
            'removal_limit' => $removalLimit,
        ]);

        $this->startNewRequest();
    }
}
