<?php

namespace Tests\Feature\Admin;

use App\Enums\Permission;
use App\Models\Event;
use App\Models\Fir;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\RoleAssignments;
use App\Services\Auth\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoleAssignmentManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_can_give_a_role_across_the_hub_or_in_one_fir_and_take_it_away(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->rated()->create(['name' => 'Kim']);
        $copenhagen = Fir::factory()->create(['icao' => 'EKDK', 'name' => 'Copenhagen']);
        $staff = Role::findByName(Roles::EVENT_STAFF);

        $this->actingAs($admin)->post("/admin/users/{$user->id}/roles", ['role_id' => $staff->id, 'fir_id' => $copenhagen->id])
            ->assertRedirect("/admin/users/{$user->id}")
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/admin/users/{$user->id}/roles", ['role_id' => Role::findByName(Roles::VACC_STAFF)->id, 'fir_id' => null])
            ->assertSessionHasNoErrors();

        $this->assertTrue($user->fresh()->can('create', [Event::class, $copenhagen]));
        $this->assertFalse($user->fresh()->can('create', [Event::class, Fir::factory()->create(['icao' => 'ESAA'])]));

        $this->actingAs($admin)->get("/admin/users/{$user->id}")->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Users/Edit')
            ->where('user.roles', ['Event Staff · EKDK', 'vACC Staff'])
            ->has('assignments', 2)
            ->where('assignments.0.role', Roles::VACC_STAFF)
            ->where('assignments.0.fir', null)
            ->where('assignments.1.role', Roles::EVENT_STAFF)
            ->where('assignments.1.fir', ['icao' => 'EKDK', 'name' => 'Copenhagen'])
            ->where('assignments.1.canRemove', true)
            ->where('firs.0.icao', 'EKDK')
        );

        $assignment = $user->roleAssignments()->where('fir_id', $copenhagen->id)->sole();
        $this->actingAs($admin)->delete("/admin/users/{$user->id}/roles/{$assignment->id}")
            ->assertRedirect("/admin/users/{$user->id}");

        $this->assertModelMissing($assignment);
        $this->assertSame(1, $user->roleAssignments()->count());
    }

    public function test_the_same_role_cannot_be_given_twice_in_the_same_place(): void
    {
        $admin = User::factory()->admin()->create();
        $copenhagen = Fir::factory()->create(['icao' => 'EKDK']);
        $user = User::factory()->staff($copenhagen)->create(['name' => 'Kim']);

        $this->actingAs($admin)
            ->post("/admin/users/{$user->id}/roles", ['role_id' => Role::findByName(Roles::EVENT_STAFF)->id, 'fir_id' => $copenhagen->id])
            ->assertSessionHasErrors(['roles' => 'Kim already has Event Staff · EKDK.']);

        // Across the hub is a different place.
        $this->actingAs($admin)
            ->post("/admin/users/{$user->id}/roles", ['role_id' => Role::findByName(Roles::EVENT_STAFF)->id])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, $user->roleAssignments()->count());
    }

    public function test_administrator_can_only_be_given_across_the_hub(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->actingAs($admin)
            ->post("/admin/users/{$user->id}/roles", ['role_id' => Role::findByName(Roles::ADMINISTRATOR)->id, 'fir_id' => Fir::factory()->create()->id])
            ->assertSessionHasErrors(['roles' => 'Administrator always applies across the hub.']);

        $this->assertSame(0, $user->roleAssignments()->count());
    }

    public function test_someone_who_manages_users_in_a_fir_can_give_and_take_away_roles_there(): void
    {
        $copenhagen = Fir::factory()->create(['icao' => 'EKDK']);
        $manager = $this->userManager($copenhagen);
        $user = User::factory()->create(['name' => 'Kim']);
        $staff = Role::findByName(Roles::EVENT_STAFF);

        $this->actingAs($manager)->post("/admin/users/{$user->id}/roles", ['role_id' => $staff->id, 'fir_id' => $copenhagen->id])
            ->assertRedirect("/admin/users/{$user->id}")
            ->assertSessionHasNoErrors();
        $assignment = $user->roleAssignments()->sole();

        $this->actingAs($manager)->delete("/admin/users/{$user->id}/roles/{$assignment->id}")
            ->assertRedirect("/admin/users/{$user->id}");
        $this->assertModelMissing($assignment);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function refusals(): array
    {
        return [
            'in another FIR' => [Roles::EVENT_STAFF, 'ESAA', 'You can only give or take away roles in FIRs where you manage users.'],
            'Hub-wide' => [Roles::EVENT_STAFF, 'hub', 'You can only give or take away roles across the hub if you manage users across the hub.'],
            'a Role that allows more' => [Roles::VACC_STAFF, 'EKDK', 'You can’t give or take away vACC Staff, because it allows more than you can do yourself.'],
            'Administrator' => [Roles::ADMINISTRATOR, 'hub', 'Only Administrators can give or take away Administrator.'],
        ];
    }

    #[DataProvider('refusals')]
    public function test_giving_or_taking_away_a_role_they_may_not_is_forbidden_with_a_message(string $roleName, string $place, string $message): void
    {
        $copenhagen = Fir::factory()->create(['icao' => 'EKDK']);
        $fir = match ($place) {
            'EKDK' => $copenhagen,
            'ESAA' => Fir::factory()->create(['icao' => 'ESAA']),
            'hub' => null,
        };
        $manager = $this->userManager($copenhagen);
        $role = Role::findByName($roleName);
        $user = User::factory()->create();

        $this->actingAs($manager)->postJson("/admin/users/{$user->id}/roles", ['role_id' => $role->id, 'fir_id' => $fir?->id])
            ->assertForbidden()
            ->assertJson(['message' => $message]);
        $this->assertSame(0, $user->roleAssignments()->count());

        $holder = tap(User::factory()->create(), fn (User $holder) => app(RoleAssignments::class)->give($holder, $role, $fir));
        $assignment = $holder->roleAssignments()->sole();

        $this->actingAs($manager)->deleteJson("/admin/users/{$holder->id}/roles/{$assignment->id}")
            ->assertForbidden()
            ->assertJson(['message' => $message]);
        $this->assertModelExists($assignment);
    }

    public function test_the_user_page_only_offers_roles_they_may_give_or_take_away(): void
    {
        // A user manager who can't manage events can't make anyone Event Staff, or an Administrator.
        $manager = User::factory()->create();
        app(RoleAssignments::class)->give($manager, Role::create(['name' => 'User Manager', 'permissions' => [Permission::ManageUsers->value]]));
        $staff = User::factory()->staff()->create();

        $this->actingAs($manager)->get("/admin/users/{$staff->id}")->assertInertia(fn (Assert $page) => $page
            ->where('assignments.0.canRemove', false)
            ->where('roles.0.name', Roles::ADMINISTRATOR)
            ->where('roles.0.grantableIn', [])
            ->where('roles.0.hubWideOnly', true)
            ->missing('roles.0.hubOnly')
            ->where('roles.2.name', 'User Manager')
            ->where('roles.2.grantableIn', [null])
        );
    }

    /**
     * Who views Kim's page, where they're offered each Role (Hub-wide as null, then FIRs by ICAO)
     * and which of Kim's Role Assignments they may take away.
     *
     * Kim is vACC Staff Hub-wide, Event Staff in EKDK and ESAA, and User Manager in EKDK.
     *
     * - EKDK manager: manages users and is Event Staff in EKDK.
     * - EKDK user manager: only manages users, in EKDK, so can't give Event Staff.
     * - Hub-wide manager: manages users and is Event Staff Hub-wide, but can't view events.
     *
     * The policy matrix's other holders (Event Staff, a Controller, a Pilot) manage users nowhere,
     * so they can't open the page at all.
     *
     * @return array<string, array{string, array<string, list<string|null>>, array<string, bool>}>
     */
    public static function viewers(): array
    {
        return [
            'Administrator' => ['administrator', [
                Roles::ADMINISTRATOR => [null],
                Roles::EVENT_STAFF => [null, 'EKDK', 'ESAA'],
                'User Manager' => [null, 'EKDK', 'ESAA'],
                Roles::VACC_STAFF => [null, 'EKDK', 'ESAA'],
            ], [
                'vACC Staff' => true,
                'Event Staff · EKDK' => true,
                'Event Staff · ESAA' => true,
                'User Manager · EKDK' => true,
            ]],
            'hub-wide manager' => ['hub-manager', [
                Roles::ADMINISTRATOR => [],
                Roles::EVENT_STAFF => [null, 'EKDK', 'ESAA'],
                'User Manager' => [null, 'EKDK', 'ESAA'],
                Roles::VACC_STAFF => [],
            ], [
                'vACC Staff' => false,
                'Event Staff · EKDK' => true,
                'Event Staff · ESAA' => true,
                'User Manager · EKDK' => true,
            ]],
            'EKDK manager' => ['ekdk-manager', [
                Roles::ADMINISTRATOR => [],
                Roles::EVENT_STAFF => ['EKDK'],
                'User Manager' => ['EKDK'],
                Roles::VACC_STAFF => [],
            ], [
                'vACC Staff' => false,
                'Event Staff · EKDK' => true,
                'Event Staff · ESAA' => false,
                'User Manager · EKDK' => true,
            ]],
            'EKDK user manager' => ['ekdk-user-manager', [
                Roles::ADMINISTRATOR => [],
                Roles::EVENT_STAFF => [],
                'User Manager' => ['EKDK'],
                Roles::VACC_STAFF => [],
            ], [
                'vACC Staff' => false,
                'Event Staff · EKDK' => false,
                'Event Staff · ESAA' => false,
                'User Manager · EKDK' => true,
            ]],
        ];
    }

    /**
     * @param  string  $viewer  Who views Kim's page, as named in viewers().
     * @param  array<string, list<string|null>>  $offered
     * @param  array<string, bool>  $removable
     */
    #[DataProvider('viewers')]
    public function test_the_user_page_offers_each_role_where_the_viewer_may_give_it_and_removes_what_they_may_take_away(string $viewer, array $offered, array $removable): void
    {
        $ekdk = Fir::factory()->create(['icao' => 'EKDK']);
        $esaa = Fir::factory()->create(['icao' => 'ESAA']);
        $userManager = Role::create(['name' => 'User Manager', 'permissions' => [Permission::ManageUsers->value]]);
        $roleAssignments = app(RoleAssignments::class);
        $actor = match ($viewer) {
            'administrator' => User::factory()->admin()->create(),
            'hub-manager' => tap(User::factory()->staff()->create(), fn (User $user) => $roleAssignments->give($user, $userManager)),
            'ekdk-manager' => tap(User::factory()->staff($ekdk)->create(), fn (User $user) => $roleAssignments->give($user, $userManager, $ekdk)),
            'ekdk-user-manager' => tap(User::factory()->create(), fn (User $user) => $roleAssignments->give($user, $userManager, $ekdk)),
        };
        $kim = User::factory()->create();
        $roleAssignments->give($kim, Roles::VACC_STAFF);
        $roleAssignments->give($kim, Roles::EVENT_STAFF, $ekdk);
        $roleAssignments->give($kim, Roles::EVENT_STAFF, $esaa);
        $roleAssignments->give($kim, $userManager, $ekdk);
        $icaos = [$ekdk->id => 'EKDK', $esaa->id => 'ESAA'];

        $this->actingAs($actor)->get("/admin/users/{$kim->id}")->assertInertia(fn (Assert $page) => $page
            ->where('roles', fn ($roles) => collect($roles)
                ->mapWithKeys(fn (array $role) => [$role['name'] => array_map(fn (?int $fir) => $fir === null ? null : $icaos[$fir], $role['grantableIn'])])
                ->all() === $offered)
            ->where('assignments', fn ($assignments) => collect($assignments)
                ->mapWithKeys(fn (array $assignment) => [$assignment['role'].($assignment['fir'] ? ' · '.$assignment['fir']['icao'] : '') => $assignment['canRemove']])
                ->all() === $removable)
        );
    }

    public function test_the_last_administrator_cannot_be_removed(): void
    {
        $admin = User::factory()->admin()->create();
        $assignment = $admin->roleAssignments()->sole();

        $this->actingAs($admin)->delete("/admin/users/{$admin->id}/roles/{$assignment->id}")
            ->assertSessionHasErrors(['roles' => 'The hub needs at least one Administrator, so this person has to stay one.']);
        $this->assertModelExists($assignment);

        // With a second Administrator, either can step down.
        User::factory()->admin()->create();
        $this->actingAs($admin)->delete("/admin/users/{$admin->id}/roles/{$assignment->id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($assignment);
    }

    public function test_an_assignment_can_only_be_removed_through_its_own_user(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->staff()->create();
        $someoneElse = User::factory()->create();

        $this->actingAs($admin)
            ->delete("/admin/users/{$someoneElse->id}/roles/{$staff->roleAssignments()->sole()->id}")
            ->assertNotFound();
    }

    public function test_only_people_who_manage_users_can_change_roles(): void
    {
        $user = User::factory()->create();

        $this->actingAs(User::factory()->staff()->create())
            ->post("/admin/users/{$user->id}/roles", ['role_id' => Role::findByName(Roles::EVENT_STAFF)->id])
            ->assertForbidden();
    }

    public function test_users_can_be_filtered_by_a_role_held_in_a_fir(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Ada Admin']);
        $copenhagen = Fir::factory()->create();
        $sweden = Fir::factory()->create();
        User::factory()->staff($copenhagen)->create(['name' => 'Copenhagen Staff']);
        User::factory()->staff($sweden)->create(['name' => 'Sweden Staff']);
        User::factory()->staff()->create(['name' => 'Hub Staff']);
        User::factory()->vaccStaff($copenhagen)->create(['name' => 'Copenhagen Director']);
        $staffRole = Role::findByName(Roles::EVENT_STAFF)->id;

        $this->actingAs($admin)->get("/admin/users?role={$staffRole}&fir={$copenhagen->id}")->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.name', 'Copenhagen Staff')
            ->where('filters.fir', $copenhagen->id)
        );

        $this->actingAs($admin)->get("/admin/users?fir={$copenhagen->id}")->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 2)
            ->where('users.data.0.name', 'Copenhagen Director')
            ->where('users.data.1.name', 'Copenhagen Staff')
        );
    }

    /**
     * Someone who manages users and is Event Staff in the FIR, so can give Event Staff there.
     */
    private function userManager(Fir $fir): User
    {
        $manager = User::factory()->staff($fir)->create();
        app(RoleAssignments::class)->give($manager, Role::create(['name' => 'User Manager', 'permissions' => [Permission::ManageUsers->value]]), $fir);

        return $manager;
    }
}
