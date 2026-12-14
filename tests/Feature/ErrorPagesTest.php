<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Fir;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\RoleAssignments;
use App\Services\Auth\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_pages_show_the_hubs_own_error_page(): void
    {
        $this->get('/no-such-page')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 404)->has('vacc'));

        $this->get('/events/999999')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 404));
    }

    public function test_pages_you_may_not_see_show_the_error_page_with_your_session(): void
    {
        $controller = User::factory()->controller()->create(['name' => 'Tower Controller']);

        $this->actingAs($controller)
            ->get('/events/create')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 403)->where('auth.user.name', 'Tower Controller')->where('message', null));
    }

    public function test_a_refusal_with_a_reason_shows_the_reason_on_the_error_page(): void
    {
        $ekdk = Fir::factory()->create(['icao' => 'EKDK']);
        $esaa = Fir::factory()->create(['icao' => 'ESAA']);
        $manager = User::factory()->staff($ekdk)->create();
        app(RoleAssignments::class)->give($manager, Role::create(['name' => 'User Manager', 'permissions' => [Permission::ManageUsers->value]]), $ekdk);
        $kim = User::factory()->create();
        $inSweden = app(RoleAssignments::class)->give($kim, Roles::EVENT_STAFF, $esaa);

        $this->actingAs($manager)
            ->delete("/admin/users/{$kim->id}/roles/{$inSweden->id}")
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Error')
                ->where('status', 403)
                ->where('message', 'You can only give or take away roles in FIRs where you manage users.'));
    }

    public function test_only_refusals_show_their_message(): void
    {
        $this->get('/no-such-page')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('message', null));
    }

    public function test_json_clients_still_get_json(): void
    {
        $this->getJson('/no-such-page')->assertNotFound()->assertJsonStructure(['message']);
    }
}
