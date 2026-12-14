<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Fir;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Policies\RoleAssignmentPolicy;
use App\Services\Auth\RoleAssignments;
use App\Services\Auth\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoleAssignmentPolicyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Who holds what, the Role given or taken away and where (EKDK, ESAA or Hub-wide), and
     * whether they may give it (`create`) and take it away (`delete`) there.
     *
     * - EKDK manager: manages users and is Event Staff in EKDK.
     * - EKDK user manager: only manages users, in EKDK, so can't give Event Staff.
     *
     * @return array<string, array{string, string, string, bool}>
     */
    public static function matrix(): array
    {
        return [
            'EKDK manager giving Event Staff in EKDK' => ['ekdk-manager', Roles::EVENT_STAFF, 'EKDK', true],
            'EKDK manager giving User Manager in EKDK' => ['ekdk-manager', 'User Manager', 'EKDK', true],
            'EKDK manager giving Event Staff in ESAA' => ['ekdk-manager', Roles::EVENT_STAFF, 'ESAA', false],
            'EKDK manager giving Event Staff Hub-wide' => ['ekdk-manager', Roles::EVENT_STAFF, 'hub', false],
            'EKDK manager giving vACC Staff in EKDK' => ['ekdk-manager', Roles::VACC_STAFF, 'EKDK', false],
            'EKDK manager giving Administrator' => ['ekdk-manager', Roles::ADMINISTRATOR, 'hub', false],
            'EKDK user manager giving User Manager in EKDK' => ['ekdk-user-manager', 'User Manager', 'EKDK', true],
            'EKDK user manager giving Event Staff in EKDK' => ['ekdk-user-manager', Roles::EVENT_STAFF, 'EKDK', false],
            'hub-wide manager giving Event Staff in ESAA' => ['hub-manager', Roles::EVENT_STAFF, 'ESAA', true],
            'hub-wide manager giving Event Staff Hub-wide' => ['hub-manager', Roles::EVENT_STAFF, 'hub', true],
            'hub-wide manager giving Administrator' => ['hub-manager', Roles::ADMINISTRATOR, 'hub', false],
            'EKDK Event Staff giving Event Staff in EKDK' => ['ekdk-staff', Roles::EVENT_STAFF, 'EKDK', false],
            'Controller giving Event Staff in EKDK' => ['controller', Roles::EVENT_STAFF, 'EKDK', false],
            'pilot giving Event Staff Hub-wide' => ['pilot', Roles::EVENT_STAFF, 'hub', false],
            'Administrator giving vACC Staff in ESAA' => ['administrator', Roles::VACC_STAFF, 'ESAA', true],
            'Administrator giving Administrator' => ['administrator', Roles::ADMINISTRATOR, 'hub', true],
        ];
    }

    #[DataProvider('matrix')]
    public function test_who_may_give_and_take_away_a_role_depends_on_where_they_manage_users_and_what_they_can_do(string $holder, string $roleName, string $place, bool $allowed): void
    {
        $ekdk = Fir::factory()->create(['icao' => 'EKDK']);
        $esaa = Fir::factory()->create(['icao' => 'ESAA']);
        $userManager = Role::create(['name' => 'User Manager', 'permissions' => [Permission::ManageUsers->value]]);
        $user = $this->holder($holder, $ekdk, $userManager);

        $role = Role::findByName($roleName);
        $fir = match ($place) {
            'EKDK' => $ekdk,
            'ESAA' => $esaa,
            'hub' => null,
        };
        $assignment = app(RoleAssignments::class)->give(User::factory()->create(), $role, $fir);
        $gate = Gate::forUser($user);

        $this->assertSame(
            ['create' => $allowed, 'delete' => $allowed],
            [
                'create' => $gate->allows('create', [RoleAssignment::class, $role, $fir]),
                'delete' => $gate->allows('delete', $assignment),
            ],
        );
    }

    public function test_role_assignments_are_checked_by_the_role_assignment_policy(): void
    {
        $this->assertInstanceOf(RoleAssignmentPolicy::class, Gate::getPolicyFor(RoleAssignment::class));
    }

    /**
     * Someone holding the given roles, as named in matrix().
     */
    private function holder(string $holder, Fir $ekdk, Role $userManager): User
    {
        $roleAssignments = app(RoleAssignments::class);

        return match ($holder) {
            'administrator' => User::factory()->admin()->create(),
            'hub-manager' => tap(User::factory()->staff()->create(), fn (User $user) => $roleAssignments->give($user, $userManager)),
            'ekdk-manager' => tap(User::factory()->staff($ekdk)->create(), fn (User $user) => $roleAssignments->give($user, $userManager, $ekdk)),
            'ekdk-user-manager' => tap(User::factory()->create(), fn (User $user) => $roleAssignments->give($user, $userManager, $ekdk)),
            'ekdk-staff' => User::factory()->staff($ekdk)->create(),
            'controller' => User::factory()->controller()->create(),
            'pilot' => User::factory()->create(),
        };
    }
}
