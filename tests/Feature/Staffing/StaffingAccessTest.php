<?php

namespace Tests\Feature\Staffing;

use App\Enums\Permission;
use App\Models\Event;
use App\Models\Fir;
use App\Models\Role;
use App\Models\User;
use App\Policies\EventPolicy;
use App\Services\Auth\Authorization;
use App\Services\Auth\Controllers;
use App\Services\Auth\RoleAssignments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StaffingAccessTest extends TestCase
{
    use RefreshDatabase;

    private Fir $ekdk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-01 12:00', 'UTC'));
        $this->ekdk = Fir::factory()->create(['icao' => 'EKDK']);
    }

    public function test_managing_staffing_in_a_fir_covers_that_firs_events_only(): void
    {
        $staffingStaff = User::factory()->create();
        app(RoleAssignments::class)->give(
            $staffingStaff,
            Role::create(['name' => 'Staffing Staff', 'permissions' => [Permission::ManageStaffing->value]]),
            $this->ekdk,
        );
        $own = Event::factory()->withOpenInterest()->create(['fir_id' => $this->ekdk->id]);
        $other = Event::factory()->withOpenInterest()->create(['fir_id' => Fir::factory()->create(['icao' => 'ESAA'])->id]);

        $this->actingAs($staffingStaff);
        foreach ($this->visitEveryStaffingRoute($own) as $response) {
            $this->assertAllowed($response);
        }
        $this->assertNotNull($own->occurrences()->sole()->roster_published_at);

        foreach ($this->visitEveryStaffingRoute($other) as $response) {
            $response->assertForbidden();
        }
        $this->assertNull($other->occurrences()->sole()->roster_published_at);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function peopleWithoutStaffingAccess(): array
    {
        return [
            'Pilot' => ['pilot'],
            'Controller' => ['controller'],
            'vACC Staff' => ['vacc-staff'],
        ];
    }

    #[DataProvider('peopleWithoutStaffingAccess')]
    public function test_people_who_may_not_manage_staffing_are_refused_every_staffing_route(string $holder): void
    {
        $user = match ($holder) {
            'pilot' => User::factory()->create(),
            'controller' => User::factory()->controller(fir: $this->ekdk)->create(),
            'vacc-staff' => User::factory()->vaccStaff($this->ekdk)->create(),
        };
        $event = Event::factory()->withOpenInterest()->create(['fir_id' => $this->ekdk->id]);

        $this->actingAs($user);
        foreach ($this->visitEveryStaffingRoute($event) as $response) {
            $response->assertForbidden();
        }

        $this->assertNull($event->occurrences()->sole()->roster_published_at);
    }

    public function test_the_staffing_routes_are_checked_by_the_event_policy_alone(): void
    {
        Gate::policy(Event::class, get_class(new class(app(Authorization::class), app(Controllers::class)) extends EventPolicy
        {
            public function manageStaffing(User $user, Event $event): bool
            {
                return true;
            }
        }));
        $event = Event::factory()->withOpenInterest()->create(['fir_id' => $this->ekdk->id]);

        $this->actingAs(User::factory()->create());
        foreach ($this->visitEveryStaffingRoute($event) as $response) {
            $this->assertAllowed($response);
        }
    }

    private function assertAllowed(TestResponse $response): void
    {
        $response->assertSessionHasNoErrors();
        $this->assertTrue($response->isOk() || $response->isRedirect(), "Expected the page or a redirect, got {$response->status()}.");
    }

    /**
     * Open the planner, save the settings and plan, then hide and publish the roster.
     *
     * @param  Event  $event  The event whose staffing routes are visited, on its only date.
     * @return array<string, TestResponse>
     */
    private function visitEveryStaffingRoute(Event $event): array
    {
        $occurrence = $event->occurrences()->sole();

        return [
            'staffing page' => $this->get("/events/{$event->getRouteKey()}/staffing"),
            'staffing settings' => $this->put("/events/{$event->getRouteKey()}/staffing", [
                'mode' => 'open_interest',
                'interest_opens_hours' => 336,
                'interest_closes_hours' => 48,
            ]),
            'staffing plan' => $this->put("/events/{$event->getRouteKey()}/staffing/plan", [
                'occurrence_id' => $occurrence->id,
                'positions' => [['key' => -1, 'callsign' => 'EKCH_TWR']],
            ]),
            'hide a roster' => $this->delete("/occurrences/{$occurrence->id}/roster/publish"),
            'publish a roster' => $this->post("/occurrences/{$occurrence->id}/roster/publish"),
        ];
    }
}
