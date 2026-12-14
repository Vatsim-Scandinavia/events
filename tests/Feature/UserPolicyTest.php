<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Fir;
use App\Models\Role;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Services\Auth\RoleAssignments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserPolicyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, bool, bool}>
     */
    public static function holders(): array
    {
        return [
            'Administrator' => ['administrator', true, true],
            'hub-wide user manager' => ['hub-manager', true, false],
            'EKDK user manager' => ['ekdk-manager', true, false],
            'hub-wide Event Staff' => ['hub-staff', false, false],
            'EKDK Event Staff' => ['ekdk-staff', false, false],
            'hub-wide vACC Staff' => ['hub-vacc', false, false],
            'Controller' => ['controller', false, false],
            'pilot' => ['pilot', false, false],
        ];
    }

    #[DataProvider('holders')]
    public function test_only_people_who_manage_users_somewhere_may_see_users(string $holder, bool $allowed, bool $seesEmails): void
    {
        $user = $this->holder($holder);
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

    #[DataProvider('holders')]
    public function test_only_administrators_may_see_email_addresses(string $holder, bool $managesUsers, bool $seesEmails): void
    {
        $user = $this->holder($holder);

        $this->assertSame($seesEmails, Gate::forUser($user)->allows('viewEmail', User::class));
    }

    public function test_users_are_checked_by_the_user_policy(): void
    {
        $this->assertInstanceOf(UserPolicy::class, Gate::getPolicyFor(User::class));
    }

    /**
     * Someone holding the given roles, as named in holders().
     */
    private function holder(string $holder): User
    {
        $ekdk = Fir::factory()->create(['icao' => 'EKDK']);
        $managers = Role::create(['name' => 'User Manager', 'permissions' => [Permission::ManageUsers->value]]);

        return match ($holder) {
            'administrator' => User::factory()->admin()->create(),
            'hub-manager' => tap(User::factory()->create(), fn (User $user) => app(RoleAssignments::class)->give($user, $managers)),
            'ekdk-manager' => tap(User::factory()->create(), fn (User $user) => app(RoleAssignments::class)->give($user, $managers, $ekdk)),
            'hub-staff' => User::factory()->staff()->create(),
            'ekdk-staff' => User::factory()->staff($ekdk)->create(),
            'hub-vacc' => User::factory()->vaccStaff()->create(),
            'controller' => User::factory()->controller()->create(),
            'pilot' => User::factory()->create(),
        };
    }
}
