<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\ControllerAccess;
use App\Models\Fir;
use App\Models\Role;
use App\Models\User;
use App\Policies\ControllerAccessPolicy;
use App\Services\Auth\RoleAssignments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ControllerAccessPolicyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Who holds what, where (EKDK, ESAA or Hub-wide) someone gets manual Controller Access, and
     * whether they may give it (`create`) and take it away (`delete`) there.
     *
     * @return array<string, array{string, string, bool}>
     */
    public static function matrix(): array
    {
        return [
            'EKDK user manager in EKDK' => ['ekdk-user-manager', 'EKDK', true],
            'EKDK user manager in ESAA' => ['ekdk-user-manager', 'ESAA', false],
            'EKDK user manager Hub-wide' => ['ekdk-user-manager', 'hub', false],
            'Hub-wide user manager in ESAA' => ['hub-user-manager', 'ESAA', true],
            'Hub-wide user manager Hub-wide' => ['hub-user-manager', 'hub', true],
            'EKDK Event Staff in EKDK' => ['ekdk-staff', 'EKDK', false],
            'Controller in EKDK' => ['controller', 'EKDK', false],
            'pilot Hub-wide' => ['pilot', 'hub', false],
            'Administrator in ESAA' => ['administrator', 'ESAA', true],
            'Administrator Hub-wide' => ['administrator', 'hub', true],
        ];
    }

    #[DataProvider('matrix')]
    public function test_who_may_give_and_take_away_manual_controller_access_depends_on_where_they_manage_users(string $holder, string $place, bool $allowed): void
    {
        $ekdk = Fir::factory()->create(['icao' => 'EKDK']);
        $esaa = Fir::factory()->create(['icao' => 'ESAA']);
        $user = $this->holder($holder, $ekdk);

        $fir = match ($place) {
            'EKDK' => $ekdk,
            'ESAA' => $esaa,
            'hub' => null,
        };
        $access = ControllerAccess::factory()->create(['fir_id' => $fir?->id]);
        $gate = Gate::forUser($user);

        $this->assertSame(
            ['create' => $allowed, 'delete' => $allowed],
            [
                'create' => $gate->allows('create', [ControllerAccess::class, $fir]),
                'delete' => $gate->allows('delete', $access),
            ],
        );
    }

    public function test_controller_access_is_checked_by_the_controller_access_policy(): void
    {
        $this->assertInstanceOf(ControllerAccessPolicy::class, Gate::getPolicyFor(ControllerAccess::class));
    }

    /**
     * Someone holding the given roles, as named in matrix().
     */
    private function holder(string $holder, Fir $ekdk): User
    {
        $userManager = Role::create(['name' => 'User Manager', 'permissions' => [Permission::ManageUsers->value]]);
        $roleAssignments = app(RoleAssignments::class);

        return match ($holder) {
            'administrator' => User::factory()->admin()->create(),
            'hub-user-manager' => tap(User::factory()->create(), fn (User $user) => $roleAssignments->give($user, $userManager)),
            'ekdk-user-manager' => tap(User::factory()->create(), fn (User $user) => $roleAssignments->give($user, $userManager, $ekdk)),
            'ekdk-staff' => User::factory()->staff($ekdk)->create(),
            'controller' => User::factory()->controller()->create(),
            'pilot' => User::factory()->create(),
        };
    }
}
