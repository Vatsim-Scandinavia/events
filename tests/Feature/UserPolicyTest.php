<?php

namespace Tests\Feature;

use App\Auth\RoleAssignments;
use App\Enums\Permission;
use App\Models\Fir;
use App\Models\Role;
use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserPolicyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, bool}>
     */
    public static function holders(): array
    {
        return [
            'Administrator' => ['administrator', true],
            'hub-wide user manager' => ['hub-manager', true],
            'EKDK user manager' => ['ekdk-manager', true],
            'hub-wide Event Staff' => ['hub-staff', false],
            'EKDK Event Staff' => ['ekdk-staff', false],
            'hub-wide vACC Staff' => ['hub-vacc', false],
            'Controller' => ['controller', false],
            'pilot' => ['pilot', false],
        ];
    }

    #[DataProvider('holders')]
    public function test_only_people_who_manage_users_somewhere_may_see_users(string $holder, bool $allowed): void
    {
        $ekdk = Fir::factory()->create(['icao' => 'EKDK']);
        $managers = fn () => Role::firstOrCreate(['name' => 'User Manager'], ['permissions' => [Permission::ManageUsers->value]]);

        $user = match ($holder) {
            'administrator' => User::factory()->admin()->create(),
            'hub-manager' => tap(User::factory()->create(), fn (User $user) => app(RoleAssignments::class)->give($user, $managers())),
            'ekdk-manager' => tap(User::factory()->create(), fn (User $user) => app(RoleAssignments::class)->give($user, $managers(), $ekdk)),
            'hub-staff' => User::factory()->staff()->create(),
            'ekdk-staff' => User::factory()->staff($ekdk)->create(),
            'hub-vacc' => User::factory()->vaccStaff()->create(),
            'controller' => User::factory()->controller()->create(),
            'pilot' => User::factory()->create(),
        };
        // Someone with no tie to EKDK: who may be seen doesn't depend on where they hold roles.
        $someone = User::factory()->staff(Fir::factory()->create(['icao' => 'ESAA']))->create();
        $gate = Gate::forUser($user);

        $this->assertSame(
            ['viewAny' => $allowed, 'view' => $allowed],
            [
                'viewAny' => $gate->allows('viewAny', User::class),
                'view' => $gate->allows('view', $someone),
            ],
        );
    }

    public function test_users_are_checked_by_the_user_policy(): void
    {
        $this->assertInstanceOf(UserPolicy::class, Gate::getPolicyFor(User::class));
    }
}
