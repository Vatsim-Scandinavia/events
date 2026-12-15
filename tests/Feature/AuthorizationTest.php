<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\ControllerAccess;
use App\Models\Event;
use App\Models\Fir;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Services\Auth\RoleAssignments;
use App\Services\Auth\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Where a Role counts, asked through the gate: a Role held in one FIR counts there, a Role held
 * Hub-wide counts everywhere, and Administrators pass every ability.
 */
class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private Fir $copenhagen;

    private Fir $sweden;

    private Role $userManager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->copenhagen = Fir::factory()->create();
        $this->sweden = Fir::factory()->create();
        $this->userManager = Role::create(['name' => 'User Manager', 'permissions' => [Permission::ManageUsers->value]]);
    }

    public function test_a_role_held_in_one_fir_counts_there_and_anywhere_but_not_hub_wide_or_elsewhere(): void
    {
        $manager = User::factory()->withRole($this->userManager->name, $this->copenhagen)->create();
        $gate = Gate::forUser($manager);

        $this->assertTrue($gate->allows('create', [ControllerAccess::class, $this->copenhagen]));
        $this->assertFalse($gate->allows('create', [ControllerAccess::class, $this->sweden]));
        $this->assertTrue($gate->allows('viewAny', User::class));
        $this->assertFalse($gate->allows('create', [ControllerAccess::class, null]));
    }

    public function test_a_role_held_hub_wide_counts_everywhere(): void
    {
        $manager = User::factory()->withRole($this->userManager->name)->create();
        $gate = Gate::forUser($manager);

        $this->assertTrue($gate->allows('create', [ControllerAccess::class, null]));
        $this->assertTrue($gate->allows('create', [ControllerAccess::class, $this->sweden]));
        $this->assertTrue($gate->allows('viewAny', User::class));
    }

    public function test_what_someone_can_do_hub_wide_leaves_out_roles_held_in_one_fir(): void
    {
        $manager = User::factory()->vaccStaff()->withRole(Roles::EventStaff, $this->copenhagen)->create();
        app(RoleAssignments::class)->give($manager, $this->userManager);
        $eventStaff = Role::findByName(Roles::EventStaff);
        $gate = Gate::forUser($manager);

        $this->assertTrue($gate->allows('create', [RoleAssignment::class, $eventStaff, $this->copenhagen]));
        $this->assertFalse($gate->allows('create', [RoleAssignment::class, $eventStaff, null]));
    }

    public function test_administrators_pass_every_ability_without_storing_any_permission(): void
    {
        $admin = User::factory()->admin()->create();
        $draft = Event::factory()->draft()->create(['fir_id' => $this->sweden->id]);
        $gate = Gate::forUser($admin);

        $this->assertTrue(Role::findByName(Roles::Administrator)->permissions->isEmpty());
        $this->assertTrue($gate->allows('update', $draft));
        $this->assertTrue($gate->allows('staff', $draft));
        $this->assertTrue($gate->allows('create', [ControllerAccess::class, null]));
        $this->assertTrue($gate->allows('viewEmail', User::class));
    }
}
