<?php

namespace Tests\Feature\Admin;

use App\Enums\Permission;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Fir;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\RoleAssignments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EventTypeManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_administrators_can_open_the_event_type_pages(): void
    {
        $flyIn = EventType::query()->where('name', 'Fly-in')->sole();
        Event::factory()->count(2)->for($flyIn)->create();

        $this->get('/admin/event-types')->assertRedirect('/sign-in');
        $this->actingAs(User::factory()->staff()->create())->get('/admin/event-types')->assertForbidden();
        $this->actingAs(User::factory()->staff()->create())->post('/admin/event-types', ['name' => 'Tour'])->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())->get('/admin/event-types')->assertInertia(fn (Assert $page) => $page
            ->component('Admin/EventTypes/Index')
            ->where('types', fn ($types) => collect($types)->contains(['id' => $flyIn->id, 'name' => 'Fly-in', 'events' => 2]))
        );
    }

    public function test_no_one_but_administrators_may_use_any_event_type_route(): void
    {
        $flyIn = EventType::query()->where('name', 'Fly-in')->sole();
        $ekdk = Fir::factory()->create(['icao' => 'EKDK']);
        $managers = Role::create(['name' => 'User Manager', 'permissions' => [Permission::ManageUsers->value]]);
        $manager = User::factory()->create();
        $ekdkManager = User::factory()->create();
        app(RoleAssignments::class)->give($manager, $managers);
        app(RoleAssignments::class)->give($ekdkManager, $managers, $ekdk);
        $form = ['name' => 'Tour'];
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
            $this->get('/admin/event-types')->assertForbidden();
            $this->get('/admin/event-types/create')->assertForbidden();
            $this->post('/admin/event-types', $form)->assertForbidden();
            $this->get("/admin/event-types/{$flyIn->id}/edit")->assertForbidden();
            $this->put("/admin/event-types/{$flyIn->id}", $form)->assertForbidden();
            $this->delete("/admin/event-types/{$flyIn->id}")->assertForbidden();
        }

        $this->assertDatabaseHas('event_types', ['id' => $flyIn->id, 'name' => 'Fly-in']);
        $this->assertDatabaseMissing('event_types', ['name' => 'Tour']);
    }

    public function test_the_event_types_link_follows_the_view_any_event_type_ability(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/events')
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.can.viewAnyEventType', true));

        $this->actingAs(User::factory()->staff()->create())
            ->get('/events')
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.can.viewAnyEventType', false));

        Gate::policy(EventType::class, get_class(new class
        {
            public function viewAny(User $user): bool
            {
                return true;
            }
        }));

        $this->actingAs(User::factory()->staff()->create())
            ->get('/events')
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.can.viewAnyEventType', true));
    }

    public function test_an_administrator_can_add_and_rename_a_type_with_a_unique_name(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/event-types', ['name' => ' Tour '])->assertRedirect('/admin/event-types');
        $tour = EventType::query()->where('name', 'Tour')->sole();

        $this->actingAs($admin)->post('/admin/event-types', ['name' => 'Fly-in'])->assertSessionHasErrors('name');

        $this->actingAs($admin)->put("/admin/event-types/{$tour->id}", ['name' => 'Tour'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->put("/admin/event-types/{$tour->id}", ['name' => 'Airline tour'])->assertRedirect('/admin/event-types');
        $this->assertSame('Airline tour', $tour->fresh()->name);
    }

    public function test_events_of_a_deleted_type_show_as_general(): void
    {
        $type = EventType::factory()->create(['name' => 'Tour']);
        $event = Event::factory()->for($type)->create();

        $this->actingAs(User::factory()->admin()->create())->delete("/admin/event-types/{$type->id}")->assertRedirect('/admin/event-types');

        $this->assertModelMissing($type);
        $this->assertNull($event->fresh()->event_type_id);
        $this->get("/events/{$event->getRouteKey()}")->assertInertia(fn (Assert $page) => $page->where('event.type', 'General'));
    }
}
