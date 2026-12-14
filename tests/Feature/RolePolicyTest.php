<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Fir;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\RoleAssignments;
use App\Services\Auth\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RolePolicyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, bool}>
     */
    public static function holders(): array
    {
        return [
            'Administrator' => ['administrator', true],
            'hub-wide Event Staff' => ['hub-staff', false],
            'EKDK Event Staff' => ['ekdk-staff', false],
            'hub-wide vACC Staff' => ['hub-vacc', false],
            'hub-wide user manager' => ['hub-manager', false],
            'EKDK user manager' => ['ekdk-manager', false],
            'pilot' => ['pilot', false],
        ];
    }

    #[DataProvider('holders')]
    public function test_only_administrators_may_manage_roles(string $holder, bool $allowed): void
    {
        $ekdk = Fir::factory()->create(['icao' => 'EKDK']);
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
        $role = Role::findByName(Roles::EVENT_STAFF);
        $gate = Gate::forUser($user);

        $this->assertSame(
            ['viewAny' => $allowed, 'create' => $allowed, 'update' => $allowed, 'delete' => $allowed],
            [
                'viewAny' => $gate->allows('viewAny', Role::class),
                'create' => $gate->allows('create', Role::class),
                'update' => $gate->allows('update', $role),
                'delete' => $gate->allows('delete', $role),
            ],
        );
    }
}
