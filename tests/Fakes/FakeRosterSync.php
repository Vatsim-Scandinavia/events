<?php

namespace Tests\Fakes;

use App\Models\User;
use App\Services\Auth\ControllerAccessSource;
use App\Services\Auth\Controllers;
use App\Services\Integrations\Feature;
use App\Services\Integrations\Syncable;
use App\Services\Integrations\SyncContext;
use App\Services\Integrations\SyncResult;
use Closure;
use Illuminate\Console\Scheduling\Event;

/**
 * A roster sync that also decides Controller Access: it gives it, automatic and Hub-wide, to the
 * CIDs in $roster. Tests can replace what a sync does with $sync.
 */
class FakeRosterSync extends Feature implements ControllerAccessSource, Syncable
{
    /** @var list<int> */
    public static array $roster = [];

    public static bool $decided = true;

    /** @var (Closure(SyncContext): SyncResult)|null */
    public static ?Closure $sync = null;

    public function key(): string
    {
        return 'roster';
    }

    public function name(): string
    {
        return 'Roster sync';
    }

    public function description(): string
    {
        return 'Makes everyone on the fake roster a Controller, Hub-wide.';
    }

    public function schedule(Event $event): void
    {
        $event->hourly();
    }

    public function sync(SyncContext $context): SyncResult
    {
        return (self::$sync ?? fn () => SyncResult::succeeded())($context);
    }

    public function controllerAccessSourceName(): string
    {
        return 'Fake System roster sync';
    }

    public function hasDecided(): bool
    {
        return self::$decided;
    }

    public function syncController(User $user): void
    {
        if (in_array($user->id, self::$roster, true)) {
            $controllers = app(Controllers::class);
            $controllers->applyAutomaticAccess($controllers->planAutomaticAccess(collect([['user' => $user, 'fir' => null]]), $user));
        }
    }
}
