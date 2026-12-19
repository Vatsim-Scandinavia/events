<?php

namespace Tests\Fakes;

use App\Services\Integrations\Feature;

/**
 * A feature that needs the fake system's roster sync on, and counts how often it was switched off.
 */
class FakeRosterReport extends Feature
{
    public static int $switchedOff = 0;

    public function key(): string
    {
        return 'report';
    }

    public function name(): string
    {
        return 'Roster report';
    }

    public function description(): string
    {
        return 'Reports on the fake roster. Needs Roster sync on.';
    }

    public function requires(): array
    {
        return ['fake.roster'];
    }

    public function switchedOff(): void
    {
        self::$switchedOff++;
    }
}
