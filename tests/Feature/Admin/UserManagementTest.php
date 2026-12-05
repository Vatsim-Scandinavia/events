<?php

namespace Tests\Feature\Admin;

use App\Auth\RoleAssignments;
use App\Auth\Roles;
use App\Enums\ControllerGrantOrigin;
use App\Enums\Permission;
use App\Models\Event;
use App\Models\Fir;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_built_in_roles_exist_with_the_right_permissions(): void
    {
        // Administrator holds every permission by rule, so it stores none.
        $this->assertTrue(Role::findByName(Roles::ADMINISTRATOR)->permissions->isEmpty());
        $this->assertEqualsCanonicalizing(array_column(Permission::cases(), 'value'), Roles::permissionsOf(Role::findByName(Roles::ADMINISTRATOR))->pluck('value')->all());
        $this->assertEqualsCanonicalizing(
            [Permission::ManageEvents->value, Permission::ManageStaffing->value],
            Role::findByName(Roles::EVENT_STAFF)->permissions->pluck('value')->all(),
        );
        $this->assertSame([Permission::ViewEvents->value], Role::findByName(Roles::VACC_STAFF)->permissions->pluck('value')->all());
    }

    public function test_the_policies_follow_role_permissions(): void
    {
        $staff = User::factory()->staff()->create();
        $controller = User::factory()->controller()->create();

        $this->assertTrue($staff->can('create', Event::class));
        $this->assertTrue($staff->can('manageStaffing', Event::factory()->create()));
        $this->assertFalse($staff->can('viewAny', User::class));
        $this->assertFalse($controller->can('create', Event::class));

        // Taking a permission off the role takes it off everyone holding it.
        Role::findByName(Roles::EVENT_STAFF)->update(['permissions' => [Permission::ManageStaffing]]);
        $this->assertFalse($staff->fresh()->can('create', Event::class));
        $this->actingAs($staff->fresh())->get('/events/create')->assertForbidden();
    }

    public function test_people_who_manage_users_anywhere_can_open_the_user_pages_and_everyone_else_gets_a_403(): void
    {
        $ekdk = Fir::factory()->create(['icao' => 'EKDK']);
        $managers = Role::create(['name' => 'User Manager', 'permissions' => [Permission::ManageUsers->value]]);
        $hubManager = User::factory()->create();
        $ekdkManager = User::factory()->create();
        app(RoleAssignments::class)->give($hubManager, $managers);
        app(RoleAssignments::class)->give($ekdkManager, $managers, $ekdk);
        $someone = User::factory()->staff(Fir::factory()->create(['icao' => 'ESAA']))->create();

        $this->get('/admin/users')->assertRedirect('/sign-in');

        foreach ([User::factory()->admin()->create(), $hubManager, $ekdkManager] as $manager) {
            $this->actingAs($manager)->get('/admin/users')->assertOk();
            $this->actingAs($manager)->get("/admin/users/{$someone->id}")->assertOk();
        }

        $everyoneElse = [
            User::factory()->create(),
            User::factory()->controller()->create(),
            User::factory()->staff()->create(),
            User::factory()->staff($ekdk)->create(),
            User::factory()->vaccStaff()->create(),
        ];
        $assignment = $someone->roleAssignments()->firstOrFail();
        $grant = $someone->controllerGrants()->create(['fir_id' => null, 'origin' => ControllerGrantOrigin::Hand]);

        foreach ($everyoneElse as $user) {
            $this->actingAs($user);
            $this->get('/admin/users')->assertForbidden();
            $this->get("/admin/users/{$someone->id}")->assertForbidden();
            // Refused before the input is looked at, so an empty form is a 403 too.
            $this->post("/admin/users/{$someone->id}/roles", [])->assertForbidden();
            $this->delete("/admin/users/{$someone->id}/roles/{$assignment->id}")->assertForbidden();
            $this->post("/admin/users/{$someone->id}/controller-grants", ['fir_id' => 'nowhere'])->assertForbidden();
            $this->delete("/admin/users/{$someone->id}/controller-grants/{$grant->id}")->assertForbidden();
        }

        $this->assertModelExists($assignment);
        $this->assertModelExists($grant);
    }

    public function test_the_user_pages_are_checked_by_the_user_policy(): void
    {
        Gate::policy(User::class, get_class(new class
        {
            public function viewAny(User $user): bool
            {
                return true;
            }

            public function view(User $user, User $account): bool
            {
                return true;
            }
        }));
        $someone = User::factory()->create();

        $this->actingAs(User::factory()->staff()->create());
        $this->get('/admin/users')->assertOk();
        $this->get("/admin/users/{$someone->id}")->assertOk();
        // Past the policy, an empty form reaches validation instead of a 403.
        $this->post("/admin/users/{$someone->id}/roles", [])->assertSessionHasErrors('role_id');
    }

    public function test_the_users_link_follows_the_view_any_user_ability(): void
    {
        $manager = User::factory()->create();
        app(RoleAssignments::class)->give($manager, Role::create(['name' => 'User Manager', 'permissions' => [Permission::ManageUsers->value]]), Fir::factory()->create());

        $this->actingAs($manager)->get('/events')->assertInertia(fn (Assert $page) => $page->where('auth.user.can.viewAnyUser', true));
        $this->actingAs(User::factory()->staff()->create())->get('/events')->assertInertia(fn (Assert $page) => $page->where('auth.user.can.viewAnyUser', false));
    }

    public function test_users_can_be_searched_and_filtered_by_role(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Ada Admin', 'id' => 1000001]);
        User::factory()->staff()->create(['name' => 'Sam Staff', 'id' => 1234567]);
        User::factory()->create(['name' => 'Olly Observer', 'id' => 1000002]);

        $this->actingAs($admin)->get('/admin/users?search=1234')->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Users/Index')
            ->has('users.data', 1)
            ->where('users.data.0.name', 'Sam Staff')
            ->where('users.data.0.roles', ['Event Staff'])
        );

        $this->actingAs($admin)->get('/admin/users?search=sam staff')->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.name', 'Sam Staff')
        );

        $staffRole = Role::findByName(Roles::EVENT_STAFF)->id;
        $this->actingAs($admin)->get("/admin/users?role={$staffRole}")->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.name', 'Sam Staff')
        );

        $this->actingAs($admin)->get('/admin/users')->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 3)
            ->where('users.data.1.name', 'Olly Observer')
            ->where('users.data.1.roles', ['Pilot'])
        );
    }

    public function test_administrators_see_email_addresses_and_can_search_by_them(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Ada Admin']);
        $sam = User::factory()->create(['name' => 'Sam Staff', 'email' => 'sam@example.test']);

        $this->actingAs($admin)->get('/admin/users?search=sam@example')->assertInertia(fn (Assert $page) => $page
            ->where('canViewEmail', true)
            ->has('users.data', 1)
            ->where('users.data.0.email', 'sam@example.test')
        );
        $this->actingAs($admin)->get("/admin/users/{$sam->id}")->assertInertia(fn (Assert $page) => $page
            ->where('user.email', 'sam@example.test')
        );
    }

    public function test_people_who_manage_users_without_being_administrators_see_no_email_addresses(): void
    {
        $manager = User::factory()->create(['name' => 'Mia Manager']);
        app(RoleAssignments::class)->give($manager, Role::create(['name' => 'User Manager', 'permissions' => [Permission::ManageUsers->value]]), Fir::factory()->create());
        $sam = User::factory()->create(['name' => 'Sam Staff', 'email' => 'sam@example.test']);

        $this->actingAs($manager)->get('/admin/users?search=Sam')->assertInertia(fn (Assert $page) => $page
            ->where('canViewEmail', false)
            ->has('users.data', 1)
            ->missing('users.data.0.email')
        );
        $this->actingAs($manager)->get('/admin/users?search=sam@example')->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 0)
        );
        $this->actingAs($manager)->get("/admin/users/{$sam->id}")->assertInertia(fn (Assert $page) => $page
            ->missing('user.email')
        );
    }

    public function test_who_sees_email_addresses_is_decided_by_the_user_policy(): void
    {
        Gate::policy(User::class, get_class(new class
        {
            public function viewAny(User $user): bool
            {
                return true;
            }

            public function view(User $user, User $account): bool
            {
                return true;
            }

            public function viewEmail(User $user): bool
            {
                return true;
            }
        }));
        $sam = User::factory()->create(['name' => 'Sam Staff', 'email' => 'sam@example.test']);

        $this->actingAs(User::factory()->staff()->create());
        $this->get('/admin/users?search=sam@example')->assertInertia(fn (Assert $page) => $page
            ->where('canViewEmail', true)
            ->has('users.data', 1)
            ->where('users.data.0.email', 'sam@example.test')
        );
        $this->get("/admin/users/{$sam->id}")->assertInertia(fn (Assert $page) => $page->where('user.email', 'sam@example.test'));
    }

    public function test_percent_and_underscore_in_a_search_match_only_themselves(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Ada Admin']);
        User::factory()->create(['name' => 'Sam_Staff']);
        User::factory()->create(['name' => 'SamXStaff']);
        User::factory()->create(['name' => '100% Olly']);

        $this->actingAs($admin)->get('/admin/users?search=Sam_')->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.name', 'Sam_Staff')
        );
        $this->actingAs($admin)->get('/admin/users?search=%25')->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.name', '100% Olly')
        );
    }

    public function test_the_first_administrator_can_be_made_from_the_command_line(): void
    {
        $user = User::factory()->create(['id' => 1400000]);

        $this->artisan('users:make-admin', ['cid' => 1400000])->assertSuccessful();
        $this->assertTrue($this->holdsAcrossTheHub($user, Roles::ADMINISTRATOR));

        $this->artisan('users:make-admin', ['cid' => 1400000])
            ->expectsOutput("{$user->name} is already an Administrator.")
            ->assertSuccessful();
        $this->artisan('users:make-admin', ['cid' => 999])->assertFailed();
    }

    private function holdsAcrossTheHub(User $user, string $role): bool
    {
        return $user->roles()->where('name', $role)->wherePivotNull('fir_id')->exists();
    }
}
