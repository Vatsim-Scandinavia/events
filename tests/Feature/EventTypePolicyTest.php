<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\EventType;
use App\Models\Fir;
use App\Models\Role;
use App\Models\User;
use App\Policies\EventTypePolicy;
use App\Services\Auth\RoleAssignments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EventTypePolicyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, bool}>
     */
    public static function holders(): array
    {
        return [
            'Administrator' => ['administrator', true],
            'Hub-wide Event Staff' => ['hub-staff', false],
            'EKDK Event Staff' => ['ekdk-staff', false],
            'Hub-wide vACC Staff' => ['hub-vacc', false],
            'Hub-wide user manager' => ['hub-manager', false],
            'EKDK user manager' => ['ekdk-manager', false],
            'pilot' => ['pilot', false],
        ];
    }

    #[DataProvider('holders')]
    public function test_only_administrators_may_manage_event_types(string $holder, bool $allowed): void
    {
        $ekdk = Fir::factory()->create(['icao' => 'EKDK']);
        $flyIn = EventType::query()->where('name', 'Fly-in')->sole();
        $managers = fn () => Role::firstOrCreate(['name' => 'User Manager'], ['permissions' => [Permission::ManageUsers->value]]);

        $user = match ($holder) {
            'administrator' => User::factory()->admin()->create(),
            'hub-staff' => User::factory()->staff()->create(),
            'ekdk-staff' => User::factory()->staff($ekdk)->create(),
            'hub-vacc' => User::factory()->vaccStaff()->create(),
            'hub-manager' => tap(User::factory()->create(), fn (User $user) => app(RoleAssignments::class)->give($user, $managers())),
            'ekdk-manager' => tap(User::factory()->create(), fn (User $user) => app(RoleAssignments::class)->give($user, $managers(), $ekdk)),
            'pilot' => User::factory()->create(),
        };
        $gate = Gate::forUser($user);

        $this->assertSame(
            ['viewAny' => $allowed, 'create' => $allowed, 'update' => $allowed, 'delete' => $allowed],
            [
                'viewAny' => $gate->allows('viewAny', EventType::class),
                'create' => $gate->allows('create', EventType::class),
                'update' => $gate->allows('update', $flyIn),
                'delete' => $gate->allows('delete', $flyIn),
            ],
        );
    }

    public function test_event_types_are_checked_by_the_event_type_policy(): void
    {
        $this->assertInstanceOf(EventTypePolicy::class, Gate::getPolicyFor(EventType::class));
    }
}
