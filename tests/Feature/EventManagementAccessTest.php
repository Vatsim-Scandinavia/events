<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Fir;
use App\Models\User;
use App\Policies\EventPolicy;
use App\Services\Auth\Authorization;
use App\Services\Auth\Controllers;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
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
        foreach ($this->everyEventRoute($event, []) as $route => $visit) {
            $this->assertSame(403, $visit()->status(), "Expected {$route} to be refused.");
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
        foreach ($this->everyEventRoute($event, $this->validEvent()) as $route => $visit) {
            $response = $visit();
            $this->assertTrue($response->isSuccessful() || $response->isRedirect(), "Expected {$route} to be let through, got {$response->status()}.");
            $response->assertSessionHasNoErrors();

            if ($route === 'save') {
                $this->assertSame('Copenhagen Fly-in', $event->fresh()->name);
            }
        }

        $this->assertModelMissing($event);
    }

    public function test_saving_an_event_that_stays_in_its_fir_needs_only_update_on_it(): void
    {
        $this->letAnyoneManageEveryEventButCreateNone();
        $event = Event::factory()->draft()->create(['fir_id' => $this->ekdk->id]);

        $this->actingAs(User::factory()->create())
            ->put("/events/{$event->getRouteKey()}", $this->validEvent())
            ->assertSessionHasNoErrors();

        $this->assertSame('Copenhagen Fly-in', $event->fresh()->name);
    }

    public function test_the_edit_page_offers_the_events_own_fir_and_those_it_may_move_to(): void
    {
        Fir::factory()->create(['icao' => 'ENOR']);
        $esaa = Fir::factory()->create(['icao' => 'ESAA']);
        $this->letAnyoneManageEveryEventAndCreateOnlyIn($esaa);
        $event = Event::factory()->draft()->create(['fir_id' => $this->ekdk->id]);

        $this->actingAs(User::factory()->create());
        $this->get("/events/{$event->getRouteKey()}/edit")
            ->assertInertia(fn (Assert $page) => $page->where('firs', [$this->ekdk->only('id', 'icao', 'name'), $esaa->only('id', 'icao', 'name')]));
        $this->get('/events/create')
            ->assertInertia(fn (Assert $page) => $page->where('firs', [$esaa->only('id', 'icao', 'name')]));
    }

    /** Lets anyone manage every event, though nobody may create one anywhere. */
    private function letAnyoneManageEveryEventButCreateNone(): void
    {
        $this->letAnyoneManageEveryEventAndCreateOnlyIn();
    }

    /** Lets anyone manage every event, though they may create events only in the given FIRs. */
    private function letAnyoneManageEveryEventAndCreateOnlyIn(Fir ...$firs): void
    {
        $policy = get_class(new class(app(Authorization::class), app(Controllers::class)) extends EventPolicy
        {
            /** @var list<int> */
            public static array $firsToCreateIn = [];

            public function create(User $user, ?Fir $fir = null): bool
            {
                return $fir === null
                    ? self::$firsToCreateIn !== []
                    : in_array($fir->id, self::$firsToCreateIn, true);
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
        });
        $policy::$firsToCreateIn = array_map(fn (Fir $fir) => $fir->id, $firs);
        Gate::policy(Event::class, $policy);
    }

    /**
     * Each route on an event, in order: open the edit page, preview and save the event, publish,
     * cancel and restore the event and its date, then delete it. Each is visited only when
     * called, so its response can be checked before the next one.
     *
     * @param  Event  $event  The event whose routes are visited, on its only date.
     * @param  array<string, mixed>  $input  What the preview and the save send.
     * @return array<string, Closure(): TestResponse>
     */
    private function everyEventRoute(Event $event, array $input): array
    {
        $occurrence = $event->occurrences()->sole();

        return [
            'edit page' => fn () => $this->get("/events/{$event->getRouteKey()}/edit"),
            'preview the schedule' => fn () => $this->postJson("/events/{$event->getRouteKey()}/schedule", $input),
            'save' => fn () => $this->put("/events/{$event->getRouteKey()}", $input),
            'publish' => fn () => $this->post("/events/{$event->getRouteKey()}/publish"),
            'cancel a date' => fn () => $this->post("/occurrences/{$occurrence->id}/cancel"),
            'restore a date' => fn () => $this->delete("/occurrences/{$occurrence->id}/cancel"),
            'cancel the event' => fn () => $this->post("/events/{$event->getRouteKey()}/cancel"),
            'restore the event' => fn () => $this->delete("/events/{$event->getRouteKey()}/cancel"),
            'delete' => fn () => $this->delete("/events/{$event->getRouteKey()}"),
        ];
    }

    /**
     * An event in EKDK, valid both to save and to preview its schedule.
     *
     * @return array<string, mixed>
     */
    private function validEvent(): array
    {
        return [
            'fir_id' => $this->ekdk->id,
            'name' => 'Copenhagen Fly-in',
            'airports' => ['EKCH'],
            'routes' => [],
            'starts_at' => '2026-11-10 18:00',
            'ends_at' => '2026-11-10 21:00',
            'repeats' => 'none',
        ];
    }
}
