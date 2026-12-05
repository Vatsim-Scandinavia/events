<?php

namespace Tests\Feature;

use App\Auth\Authorization;
use App\Auth\Controllers;
use App\Models\Event;
use App\Models\Fir;
use App\Models\User;
use App\Policies\EventPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The routes that act on an existing event are checked by that event's own ability, not by
 * whether someone may create events.
 */
class EventManagementAccessTest extends TestCase
{
    use RefreshDatabase;

    private Fir $ekdk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-01 12:00', 'UTC'));
        $this->ekdk = Fir::factory()->create(['icao' => 'EKDK']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function peopleWithoutEventAccess(): array
    {
        return [
            'Pilot' => ['pilot'],
            'Controller' => ['controller'],
            'vACC Staff' => ['vacc-staff'],
        ];
    }

    #[DataProvider('peopleWithoutEventAccess')]
    public function test_people_who_may_not_manage_an_event_are_refused_every_route_on_it_before_their_input_is_checked(string $holder): void
    {
        $user = match ($holder) {
            'pilot' => User::factory()->create(),
            'controller' => User::factory()->controller(fir: $this->ekdk)->create(),
            'vacc-staff' => User::factory()->vaccStaff($this->ekdk)->create(),
        };
        $event = Event::factory()->draft()->create(['fir_id' => $this->ekdk->id]);

        $this->actingAs($user);
        foreach ($this->visitEveryEventRoute($event, []) as $route => $response) {
            $this->assertSame(403, $response->status(), "Expected {$route} to be refused.");
        }

        $event = $event->fresh();
        $this->assertTrue($event->isDraft());
        $this->assertNull($event->cancelled_at);
    }

    public function test_the_routes_on_an_existing_event_are_checked_by_the_event_policy_alone(): void
    {
        $this->letAnyoneManageEveryEventButCreateNone();
        $event = Event::factory()->draft()->create(['fir_id' => $this->ekdk->id]);

        $this->actingAs(User::factory()->create());
        $this->get('/events/create')->assertForbidden();
        foreach ($this->visitEveryEventRoute($event, $this->validSchedule()) as $route => $response) {
            $this->assertTrue($response->isSuccessful() || $response->isRedirect(), "Expected {$route} to be let through, got {$response->status()}.");
        }

        $this->assertModelMissing($event);
    }

    public function test_saving_an_event_that_stays_in_its_fir_needs_only_update_on_it(): void
    {
        $this->letAnyoneManageEveryEventButCreateNone();
        $event = Event::factory()->draft()->create(['fir_id' => $this->ekdk->id]);

        $this->actingAs(User::factory()->create())
            ->put("/events/{$event->getRouteKey()}", [
                ...$this->validSchedule(),
                'fir_id' => $this->ekdk->id,
                'name' => 'Copenhagen Fly-in',
                'airports' => ['EKCH'],
                'routes' => [],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Copenhagen Fly-in', $event->fresh()->name);
    }

    /** Lets anyone manage every event, though nobody may create one anywhere. */
    private function letAnyoneManageEveryEventButCreateNone(): void
    {
        Gate::policy(Event::class, get_class(new class(app(Authorization::class), app(Controllers::class)) extends EventPolicy
        {
            public function create(User $user, ?Fir $fir = null): bool
            {
                return false;
            }

            public function update(User $user, Event $event): bool
            {
                return true;
            }

            public function delete(User $user, Event $event): bool
            {
                return true;
            }

            public function publish(User $user, Event $event): bool
            {
                return true;
            }

            public function cancel(User $user, Event $event): bool
            {
                return true;
            }
        }));
    }

    /**
     * Open the edit page, preview and save the schedule, publish, cancel and restore the event
     * and its date, then delete it.
     *
     * @param  Event  $event  The event whose routes are visited, on its only date.
     * @param  array<string, mixed>  $input  What the schedule preview and save send.
     * @return array<string, TestResponse>
     */
    private function visitEveryEventRoute(Event $event, array $input): array
    {
        $occurrence = $event->occurrences()->sole();

        return [
            'edit page' => $this->get("/events/{$event->getRouteKey()}/edit"),
            'preview the schedule' => $this->postJson("/events/{$event->getRouteKey()}/schedule", $input),
            'save' => $this->put("/events/{$event->getRouteKey()}", $input),
            'publish' => $this->post("/events/{$event->getRouteKey()}/publish"),
            'cancel a date' => $this->post("/occurrences/{$occurrence->id}/cancel"),
            'restore a date' => $this->delete("/occurrences/{$occurrence->id}/cancel"),
            'cancel the event' => $this->post("/events/{$event->getRouteKey()}/cancel"),
            'restore the event' => $this->delete("/events/{$event->getRouteKey()}/cancel"),
            'delete' => $this->delete("/events/{$event->getRouteKey()}"),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function validSchedule(): array
    {
        return [
            'starts_at' => '2026-11-10 18:00',
            'ends_at' => '2026-11-10 21:00',
            'repeats' => 'none',
        ];
    }
}
