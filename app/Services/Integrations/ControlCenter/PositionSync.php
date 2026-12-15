<?php

namespace App\Services\Integrations\ControlCenter;

use App\Models\CatalogueAtcPosition;
use App\Services\Integrations\Feature;
use App\Services\Integrations\Syncable;
use App\Services\Integrations\SyncContext;
use App\Services\Integrations\SyncResult;
use Illuminate\Console\Scheduling\Event;

/**
 * Fills the ATC Position Catalogue from Control Center's positions, once a day. Switched off, it
 * takes its positions out of it again; Events keep theirs.
 */
class PositionSync extends Feature implements Syncable
{
    /** As the staffing planner accepts them. */
    private const string Callsign = '/^[A-Z0-9]+(_[A-Z0-9]+)+$/';

    private const string Frequency = '/^1[1-3]\d\.\d{2,3}$/';

    public function key(): string
    {
        return 'positions';
    }

    public function name(): string
    {
        return 'Position sync';
    }

    public function description(): string
    {
        return 'Suggests Control Center’s positions, with their frequencies, when staff add positions to an event. Syncs every day.';
    }

    public function schedule(Event $event): void
    {
        $event->daily();
    }

    public function sync(SyncContext $context): SyncResult
    {
        $listed = [];
        $skipped = [];

        foreach ((new ControlCenterApi($context->configuration))->positions() as $position) {
            $callsign = strtoupper($position['callsign']);

            if (strlen($callsign) > 20 || ! preg_match(self::Callsign, $callsign)) {
                $skipped[] = $position['callsign'];

                continue;
            }

            $listed[$callsign] = [
                'name' => $position['name'],
                'frequency' => $position['frequency'] !== null && preg_match(self::Frequency, $position['frequency']) ? $position['frequency'] : null,
            ];
        }

        $existing = CatalogueAtcPosition::query()->where('integration', $this->integrationKey())->get()->keyBy('callsign');
        $removing = $existing->keys()->diff(array_keys($listed));
        $warnings = $skipped === [] ? [] : ['Skipped positions that aren’t callsigns: '.implode(', ', $skipped).'.'];

        if (! $context->mayRemove($removing->count(), $existing->count())) {
            return SyncResult::held(
                "It would remove {$removing->count()} of {$existing->count()} positions. Check Control Center, or approve to sync anyway.",
                $warnings,
            );
        }

        CatalogueAtcPosition::query()->where('integration', $this->integrationKey())->whereIn('callsign', $removing)->delete();

        $added = 0;
        $updated = 0;

        foreach ($listed as $callsign => $details) {
            $position = $existing->get($callsign) ?? new CatalogueAtcPosition(['callsign' => $callsign, 'integration' => $this->integrationKey()]);
            $position->fill($details);

            if ($position->exists) {
                $updated += $position->isDirty() ? 1 : 0;
                $position->save();

                continue;
            }

            // Taken over from another Integration, if one had it.
            CatalogueAtcPosition::query()->where('callsign', $callsign)->delete();
            $position->save();
            $added++;
        }

        return SyncResult::succeeded($added, $updated, $removing->count(), $warnings);
    }

    public function switchedOff(): void
    {
        CatalogueAtcPosition::query()->where('integration', $this->integrationKey())->delete();
    }

    private function integrationKey(): string
    {
        return app(ControlCenter::class)->key();
    }
}
