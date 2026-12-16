<?php

namespace Tests\Feature\Staffing;

use App\Enums\Permission;
use App\Enums\StaffingMode;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\RoleAssignments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DraftStaffingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-10 12:00', 'UTC'));
    }

    public function test_the_home_page_only_shows_published_events(): void
    {
        Event::factory()->draft()->create(['name' => 'Secret Fly-in']);
        Event::factory()->create(['name' => 'Public Fly-in']);

        foreach ([null, User::factory()->staff()->create(), User::factory()->admin()->create()] as $user) {
            if ($user) {
                $this->actingAs($user);
            }

            $this->get('/')->assertInertia(fn (Assert $page) => $page
                ->where('upcomingEvents', fn ($events) => collect($events)->pluck('name')->all() === ['Public Fly-in'])
            );
        }
    }

    public function test_shifts_on_a_draft_cannot_be_booked(): void
    {
        $draft = Event::factory()->draft()->withShifts()->create([
            'starts_at' => Carbon::parse('2026-11-20 16:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-11-20 20:00', 'UTC'),
        ]);
        $occurrence = $draft->occurrences()->sole();
        $shift = $draft->positions()->create(['callsign' => 'EKCH_TWR'])->shifts()->create(['starts_offset' => 0, 'ends_offset' => 120]);

        $this->actingAs(User::factory()->controller()->create())
            ->post("/occurrences/{$occurrence->id}/shifts/{$shift->id}/booking")
            ->assertSessionHasErrors(['booking' => 'Controllers can book shifts once the event is published.']);

        $this->assertDatabaseCount('shift_bookings', 0);
    }

    public function test_interest_in_a_draft_cannot_be_shown(): void
    {
        $draft = Event::factory()->draft()->withOpenInterest()->create([
            'starts_at' => Carbon::parse('2026-11-20 18:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-11-20 22:00', 'UTC'),
            'interest_opens_hours' => 14 * 24,
            'interest_closes_hours' => 48,
        ]);
        $occurrence = $draft->occurrences()->sole();
        $tower = $draft->positions()->create(['callsign' => 'ESSA_TWR']);

        $this->actingAs(User::factory()->controller()->create())->put("/occurrences/{$occurrence->id}/interest", [
            'positions' => [$tower->id],
            'availabilities' => [['from' => '18:00', 'until' => '21:00']],
        ])->assertSessionHasErrors(['interest' => 'Controllers can show interest once the event is published.']);

        $this->assertDatabaseCount('staffing_interests', 0);
    }

    public function test_the_roster_of_a_draft_cannot_be_published(): void
    {
        $draft = Event::factory()->draft()->withOpenInterest()->create([
            'starts_at' => Carbon::parse('2026-11-20 18:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-11-20 22:00', 'UTC'),
        ]);
        $occurrence = $draft->occurrences()->sole();

        $this->actingAs(User::factory()->staff()->create())
            ->post("/occurrences/{$occurrence->id}/roster/publish")
            ->assertSessionHasErrors(['roster' => 'Publish the event before its roster.']);

        $this->assertNull($occurrence->fresh()->roster_published_at);

        // The planner knows, so it doesn't offer to publish.
        $this->actingAs(User::factory()->staff()->create())->get("/events/{$draft->getRouteKey()}/staffing")->assertInertia(fn (Assert $page) => $page
            ->where('occurrence.eventDraft', true)
        );
    }

    public function test_those_who_manage_staffing_can_still_set_up_staffing_on_a_draft(): void
    {
        $draft = Event::factory()->draft()->create();
        $staff = User::factory()->staff()->create();

        $this->actingAs($staff)->get("/events/{$draft->getRouteKey()}/staffing")->assertOk();
        $this->actingAs($staff)->put("/events/{$draft->getRouteKey()}/staffing", [
            'mode' => 'shifts',
            'interest_opens_hours' => 336,
            'interest_closes_hours' => 48,
        ])->assertSessionHasNoErrors();

        $this->assertSame(StaffingMode::Shifts, $draft->fresh()->staffing_mode);

        // The event page tells them controllers can't staff it yet.
        $this->actingAs($staff)->get("/events/{$draft->getRouteKey()}")->assertInertia(fn (Assert $page) => $page
            ->where('staffing.draft', true)
            ->where('staffing.mode', 'shifts')
        );
    }

    public function test_someone_who_only_manages_staffing_sees_a_drafts_bookings_on_the_planner(): void
    {
        $draft = Event::factory()->draft()->withShifts()->create([
            'starts_at' => Carbon::parse('2026-11-20 16:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-11-20 20:00', 'UTC'),
        ]);
        $occurrence = $draft->occurrences()->sole();
        $shift = $draft->positions()->create(['callsign' => 'EKCH_TWR'])->shifts()->create(['starts_offset' => 0, 'ends_offset' => 120]);
        $controller = User::factory()->controller()->create();
        $shift->bookings()->create(['event_occurrence_id' => $occurrence->id, 'user_id' => $controller->id]);
        $staffingStaff = User::factory()->create();
        app(RoleAssignments::class)->give($staffingStaff, Role::create(['name' => 'Staffing Staff', 'permissions' => [Permission::ManageStaffing->value]]));

        $this->actingAs($staffingStaff)->get("/events/{$draft->getRouteKey()}/staffing")->assertInertia(fn (Assert $page) => $page
            ->where('positions.0.callsign', 'EKCH_TWR')
            ->where('positions.0.shifts.0.id', $shift->id)
            ->where('positions.0.shifts.0.booking.controller.id', $controller->id)
        );
    }
}
