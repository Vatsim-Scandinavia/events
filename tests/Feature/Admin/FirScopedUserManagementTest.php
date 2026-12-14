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
use Tests\TestCase;

class FirScopedUserManagementTest extends TestCase
{
    use RefreshDatabase;

    private Fir $copenhagen;

    private Fir $sweden;

    protected function setUp(): void
    {
        parent::setUp();

        $this->copenhagen = Fir::factory()->create(['icao' => 'EKDK', 'name' => 'Copenhagen']);
        $this->sweden = Fir::factory()->create(['icao' => 'ESAA', 'name' => 'Sweden']);
    }

    /**
     * Anna leads EKDK: she manages its users, events and staffing, and nothing anywhere else.
     */
    private function anna(): User
    {
        $anna = User::factory()->create(['name' => 'Anna']);
        app(RoleAssignments::class)->give($anna,
            Role::create(['name' => 'FIR Lead', 'permissions' => [Permission::ManageUsers->value, Permission::ManageEvents->value, Permission::ManageStaffing->value]]),
            $this->copenhagen,
        );

        return $anna;
    }

    public function test_someone_who_manages_users_in_a_fir_can_find_everyone_including_newcomers(): void
    {
        $anna = $this->anna();
        User::factory()->create(['name' => 'Newcomer Nils', 'id' => 1234567]);
        User::factory()->staff($this->sweden)->create(['name' => 'Swedish Sara']);

        $this->actingAs($anna)->get('/admin/users?search=Newcomer')->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Users/Index')
            ->has('users.data', 1)
            ->where('users.data.0.name', 'Newcomer Nils')
        );

        $this->actingAs($anna)->get('/admin/users?search=1234567')->assertInertia(fn (Assert $page) => $page->has('users.data', 1));
        $this->actingAs($anna)->get('/admin/users?search=Sara')->assertInertia(fn (Assert $page) => $page->has('users.data', 1));
    }

    public function test_they_can_give_roles_in_their_fir_only(): void
    {
        $anna = $this->anna();
        $newcomer = User::factory()->create();
        $staff = Role::findByName(Roles::EVENT_STAFF);

        $this->actingAs($anna)->post("/admin/users/{$newcomer->id}/roles", ['role_id' => $staff->id, 'fir_id' => $this->copenhagen->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($this->copenhagen->id, $newcomer->roleAssignments()->sole()->fir_id);
        $this->assertTrue($newcomer->fresh()->can('create', [Event::class, $this->copenhagen]));
        $this->assertFalse($newcomer->fresh()->can('create', [Event::class, $this->sweden]));

        $this->actingAs($anna)->postJson("/admin/users/{$newcomer->id}/roles", ['role_id' => $staff->id, 'fir_id' => $this->sweden->id])
            ->assertForbidden()
            ->assertJson(['message' => 'You can only give or take away roles in FIRs where you manage users.']);
        $this->actingAs($anna)->postJson("/admin/users/{$newcomer->id}/roles", ['role_id' => $staff->id, 'fir_id' => null])
            ->assertForbidden()
            ->assertJson(['message' => 'You can only give or take away roles across the hub if you manage users across the hub.']);

        $this->assertSame(1, $newcomer->roleAssignments()->count());
    }

    public function test_they_can_only_give_roles_that_allow_nothing_beyond_what_they_can_do_in_that_fir(): void
    {
        $lead = User::factory()->create();
        app(RoleAssignments::class)->give($lead, Role::create(['name' => 'Events Lead', 'permissions' => [Permission::ManageUsers->value, Permission::ManageEvents->value]]), $this->copenhagen);
        $newcomer = User::factory()->create();

        // Event Staff also manages staffing, which this lead can't do in EKDK.
        $this->actingAs($lead)->postJson("/admin/users/{$newcomer->id}/roles", ['role_id' => Role::findByName(Roles::EVENT_STAFF)->id, 'fir_id' => $this->copenhagen->id])
            ->assertForbidden()
            ->assertJson(['message' => 'You can’t give or take away Event Staff, because it allows more than you can do yourself.']);

        // vACC Staff views every event, which this lead can't do either.
        $this->actingAs($lead)->post("/admin/users/{$newcomer->id}/roles", ['role_id' => Role::findByName(Roles::VACC_STAFF)->id, 'fir_id' => $this->copenhagen->id])
            ->assertForbidden();

        $this->assertSame(0, $newcomer->roleAssignments()->count());
    }

    public function test_they_can_take_away_roles_in_their_fir_only(): void
    {
        $anna = $this->anna();
        $kim = User::factory()->create();
        $inCopenhagen = app(RoleAssignments::class)->give($kim, Roles::EVENT_STAFF, $this->copenhagen);
        $inSweden = app(RoleAssignments::class)->give($kim, Roles::EVENT_STAFF, $this->sweden);
        $acrossTheHub = app(RoleAssignments::class)->give($kim, Roles::VACC_STAFF);

        $this->actingAs($anna)->delete("/admin/users/{$kim->id}/roles/{$inSweden->id}")->assertForbidden();
        $this->actingAs($anna)->delete("/admin/users/{$kim->id}/roles/{$acrossTheHub->id}")->assertForbidden();
        $this->assertModelExists($inSweden);
        $this->assertModelExists($acrossTheHub);

        $this->actingAs($anna)->delete("/admin/users/{$kim->id}/roles/{$inCopenhagen->id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($inCopenhagen);
    }

    public function test_the_user_page_only_offers_what_they_may_change(): void
    {
        $anna = $this->anna();
        $kim = User::factory()->create();
        app(RoleAssignments::class)->give($kim, Roles::VACC_STAFF);
        app(RoleAssignments::class)->give($kim, Roles::EVENT_STAFF, $this->copenhagen);
        app(RoleAssignments::class)->give($kim, Roles::EVENT_STAFF, $this->sweden);

        $this->actingAs($anna)->get("/admin/users/{$kim->id}")->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Users/Edit')
            ->where('firs', [['id' => $this->copenhagen->id, 'icao' => 'EKDK', 'name' => 'Copenhagen']])
            ->where('assignments.0.role', Roles::VACC_STAFF)
            ->where('assignments.0.canRemove', false)
            ->where('assignments.1.fir.icao', 'EKDK')
            ->where('assignments.1.canRemove', true)
            ->where('assignments.2.fir.icao', 'ESAA')
            ->where('assignments.2.canRemove', false)
            ->where('roles', fn ($roles) => collect($roles)->mapWithKeys(fn ($role) => [$role['name'] => $role['grantableIn']])->all() === [
                Roles::ADMINISTRATOR => [],
                Roles::EVENT_STAFF => [$this->copenhagen->id],
                'FIR Lead' => [$this->copenhagen->id],
                Roles::VACC_STAFF => [],
            ])
        );
    }

    public function test_someone_who_manages_users_across_the_hub_can_give_roles_anywhere_their_permissions_reach(): void
    {
        $manager = User::factory()->create();
        app(RoleAssignments::class)->give($manager, Role::create(['name' => 'User Manager', 'permissions' => [Permission::ManageUsers->value]]));
        app(RoleAssignments::class)->give($manager, Roles::EVENT_STAFF, $this->copenhagen);
        $newcomer = User::factory()->create();
        $staff = Role::findByName(Roles::EVENT_STAFF);

        // Managing events and staffing in EKDK, they can make someone Event Staff there, but not elsewhere.
        $this->actingAs($manager)->post("/admin/users/{$newcomer->id}/roles", ['role_id' => $staff->id, 'fir_id' => $this->copenhagen->id])
            ->assertSessionHasNoErrors();
        $this->actingAs($manager)->post("/admin/users/{$newcomer->id}/roles", ['role_id' => $staff->id, 'fir_id' => $this->sweden->id])
            ->assertForbidden();
        $this->actingAs($manager)->post("/admin/users/{$newcomer->id}/roles", ['role_id' => $staff->id, 'fir_id' => null])
            ->assertForbidden();

        $this->actingAs($manager)->get("/admin/users/{$newcomer->id}")->assertInertia(fn (Assert $page) => $page
            ->has('firs', 2)
            ->where('roles', fn ($roles) => collect($roles)->firstWhere('name', 'User Manager')['grantableIn'] === [null, $this->copenhagen->id, $this->sweden->id])
        );
    }
}
