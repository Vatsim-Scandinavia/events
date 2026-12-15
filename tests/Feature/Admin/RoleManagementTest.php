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

class RoleManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_administrators_can_open_the_role_pages(): void
    {
        $this->get('/admin/roles')->assertRedirect('/sign-in');
        $this->actingAs(User::factory()->staff()->create())->get('/admin/roles')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())->get('/admin/roles')->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Roles/Index')
            ->has('roles', 3)
            ->where('roles.0.name', Roles::Administrator)
            ->where('roles.0.builtIn', true)
            ->where('roles.1.name', Roles::EventStaff)
            ->where('roles.1.users', 1)
            ->where('roles.1.builtIn', true)
        );
    }

    public function test_no_one_but_administrators_may_use_any_role_route(): void
    {
        $ekdk = Fir::factory()->create(['icao' => 'EKDK']);
        $managers = Role::create(['name' => 'User Manager', 'permissions' => [Permission::ManageUsers->value]]);
        $manager = User::factory()->create();
        $ekdkManager = User::factory()->create();
        app(RoleAssignments::class)->give($manager, $managers);
        app(RoleAssignments::class)->give($ekdkManager, $managers, $ekdk);
        $role = Role::create(['name' => 'Roster Team', 'permissions' => []]);
        $form = ['name' => 'Renamed', 'permissions' => []];
        $everyoneElse = [
            User::factory()->staff()->create(),
            User::factory()->staff($ekdk)->create(),
            User::factory()->vaccStaff()->create(),
            User::factory()->vaccStaff($ekdk)->create(),
            $manager,
            $ekdkManager,
        ];

        foreach ($everyoneElse as $user) {
            $this->actingAs($user);
            $this->get('/admin/roles')->assertForbidden();
            $this->get('/admin/roles/create')->assertForbidden();
            $this->post('/admin/roles', $form)->assertForbidden();
            $this->get("/admin/roles/{$role->id}/edit")->assertForbidden();
            $this->put("/admin/roles/{$role->id}", $form)->assertForbidden();
            $this->delete("/admin/roles/{$role->id}")->assertForbidden();
        }

        $this->assertDatabaseHas('roles', ['id' => $role->id, 'name' => 'Roster Team']);
    }

    public function test_the_roles_link_follows_the_view_any_role_ability(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/events')
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.can.viewAnyRole', true));

        $this->actingAs(User::factory()->staff()->create())->get('/events')
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.can.viewAnyRole', false));
    }

    public function test_an_administrator_can_create_edit_and_delete_a_role(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/roles', [
            'name' => 'Roster Team',
            'permissions' => [Permission::ManageStaffing->value],
        ])->assertRedirect('/admin/roles');

        $role = Role::findByName('Roster Team');
        $this->assertSame([Permission::ManageStaffing->value], $role->permissions->pluck('value')->all());

        $this->actingAs($admin)->put("/admin/roles/{$role->id}", [
            'name' => 'Rostering',
            'permissions' => [Permission::ManageStaffing->value, Permission::ManageEvents->value],
        ])->assertRedirect('/admin/roles');

        $role->refresh();
        $this->assertSame('Rostering', $role->name);
        $this->assertEqualsCanonicalizing([Permission::ManageStaffing->value, Permission::ManageEvents->value], $role->permissions->pluck('value')->all());

        $member = User::factory()->create();
        app(RoleAssignments::class)->give($member, $role);

        $this->actingAs($admin)->delete("/admin/roles/{$role->id}")->assertRedirect('/admin/roles');
        $this->assertDatabaseMissing('roles', ['name' => 'Rostering']);
        $this->assertFalse($member->fresh()->can('manageStaffing', Event::factory()->create()));
    }

    public function test_role_names_are_unique_and_permissions_must_exist(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/roles', ['name' => 'Event Staff', 'permissions' => []])->assertSessionHasErrors('name');
        $this->actingAs($admin)->post('/admin/roles', ['name' => 'Odd', 'permissions' => ['launch-rockets']])->assertSessionHasErrors('permissions.0');
    }

    public function test_the_administrator_role_cannot_be_changed_or_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $role = Role::findByName(Roles::Administrator);

        $this->actingAs($admin)->put("/admin/roles/{$role->id}", ['name' => 'Boss', 'permissions' => []])->assertSessionHasErrors('role');
        $this->actingAs($admin)->delete("/admin/roles/{$role->id}")->assertSessionHasErrors('role');

        $role->refresh();
        $this->assertSame(Roles::Administrator, $role->name);
        $this->assertEqualsCanonicalizing(Permission::values(), Roles::permissionsOf($role)->pluck('value')->all());
    }

    public function test_other_built_in_roles_keep_their_name_but_their_permissions_can_change(): void
    {
        $admin = User::factory()->admin()->create();
        $role = Role::findByName(Roles::VaccStaff);

        $this->actingAs($admin)
            ->put("/admin/roles/{$role->id}", ['name' => 'Board', 'permissions' => []])
            ->assertSessionHasErrors(['name' => 'vACC Staff is built in, so it can’t be renamed.']);
        $this->actingAs($admin)
            ->delete("/admin/roles/{$role->id}")
            ->assertSessionHasErrors(['role' => 'vACC Staff is built in, so it can’t be deleted.']);

        $this->actingAs($admin)
            ->put("/admin/roles/{$role->id}", ['name' => Roles::VaccStaff, 'permissions' => [Permission::ViewEvents->value, Permission::ManageStaffing->value]])
            ->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(
            [Permission::ViewEvents->value, Permission::ManageStaffing->value],
            $role->fresh()->permissions->pluck('value')->all(),
        );
    }
}
