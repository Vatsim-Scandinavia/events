<?php

namespace Tests\Feature;

use App\Auth\Authorization;
use App\Auth\Roles;
use App\Auth\Where;
use App\Enums\Permission;
use App\Models\Fir;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_role_held_in_one_fir_counts_there_and_anywhere_but_not_hub_wide_or_elsewhere(): void
    {
        $copenhagen = Fir::factory()->create();
        $sweden = Fir::factory()->create();
        $staff = User::factory()->staff($copenhagen)->create();
        $authorization = app(Authorization::class);

        $this->assertTrue($authorization->holds($staff, Permission::ManageEvents, Where::in($copenhagen)));
        $this->assertFalse($authorization->holds($staff, Permission::ManageEvents, Where::in($sweden)));
        $this->assertTrue($authorization->holds($staff, Permission::ManageEvents, Where::anywhere()));
        $this->assertFalse($authorization->holds($staff, Permission::ManageEvents, Where::hub()));
    }

    public function test_a_role_held_hub_wide_counts_everywhere(): void
    {
        $sweden = Fir::factory()->create();
        $vaccStaff = User::factory()->vaccStaff()->create();
        $authorization = app(Authorization::class);

        $this->assertTrue($authorization->holds($vaccStaff, Permission::ViewEvents, Where::hub()));
        $this->assertTrue($authorization->holds($vaccStaff, Permission::ViewEvents, Where::in($sweden)));
        $this->assertTrue($authorization->holds($vaccStaff, Permission::ViewEvents, Where::anywhere()));
    }

    public function test_the_permissions_held_hub_wide_leave_out_roles_held_in_one_fir(): void
    {
        $copenhagen = Fir::factory()->create();
        $user = User::factory()->vaccStaff()->withRole(Roles::EVENT_STAFF, $copenhagen)->create();
        $authorization = app(Authorization::class);

        $this->assertEqualsCanonicalizing([Permission::ViewEvents->value], $authorization->permissionsAt($user, Where::hub())->all());
        $this->assertEqualsCanonicalizing(
            [Permission::ViewEvents->value, Permission::ManageEvents->value, Permission::ManageStaffing->value],
            $authorization->permissionsAt($user, Where::in($copenhagen))->all(),
        );
    }

    public function test_the_firs_where_a_permission_is_held_are_listed_or_every_fir_when_held_hub_wide(): void
    {
        $copenhagen = Fir::factory()->create();
        Fir::factory()->create();
        $authorization = app(Authorization::class);

        $this->assertSame([$copenhagen->id], $authorization->firsWhere(User::factory()->staff($copenhagen)->create(), Permission::ManageEvents, Permission::ViewEvents));
        $this->assertNull($authorization->firsWhere(User::factory()->vaccStaff()->create(), Permission::ManageEvents, Permission::ViewEvents));
        $this->assertSame([], $authorization->firsWhere(User::factory()->create(), Permission::ManageEvents));
    }

    public function test_administrators_hold_every_permission_everywhere_without_storing_any(): void
    {
        $admin = User::factory()->admin()->create();
        $authorization = app(Authorization::class);

        $this->assertTrue(Role::findByName(Roles::ADMINISTRATOR)->permissions->isEmpty());
        $this->assertTrue($authorization->isAdministrator($admin));
        $this->assertTrue($authorization->holds($admin, Permission::ManageUsers, Where::hub()));
        $this->assertNull($authorization->firsWhere($admin, Permission::ManageEvents));
    }
}
