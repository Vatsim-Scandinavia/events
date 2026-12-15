<?php

namespace Tests\Feature;

use App\Enums\ControllerGrantOrigin;
use App\Enums\ControllerRating;
use App\Enums\Permission;
use App\Models\ControllerGrant;
use App\Models\Event;
use App\Models\Fir;
use App\Models\IntegrationSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\Controllers;
use App\Services\Auth\RoleAssignments;
use App\Services\VaccIdentity;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SignsInThroughTheProvider;
use Tests\Fakes\FakeIntegration;
use Tests\Fakes\FakeRosterSync;
use Tests\TestCase;

/**
 * Who may staff events: Administrators, and Users with Controller Access, by their Controller
 * Rating (S1 or above in the subdivision, worked out live) or stored, automatic or manual.
 */
class ControllersTest extends TestCase
{
    use RefreshDatabase;
    use SignsInThroughTheProvider;

    private Fir $copenhagen;

    private Fir $sweden;

    protected function setUp(): void
    {
        parent::setUp();

        config(['vacc.subdivision' => null, 'integrations.registered' => [FakeIntegration::class], 'integrations.settings' => []]);
        FakeRosterSync::$roster = [];
        FakeRosterSync::$sync = null;
        FakeRosterSync::$decided = true;

        $this->copenhagen = Fir::factory()->create(['icao' => 'EKDK']);
        $this->sweden = Fir::factory()->create(['icao' => 'ESAA']);
    }

    /**
     * @return array<string, array{ControllerRating, ?string, bool, bool}>
     */
    public static function usersWithRatings(): array
    {
        return [
            'S1 in the subdivision' => [ControllerRating::S1, 'SCA', true, true],
            'C1 in the subdivision, any case' => [ControllerRating::C1, 'sca', true, true],
            'observer in the subdivision' => [ControllerRating::OBS, 'SCA', true, false],
            'S3 elsewhere' => [ControllerRating::S3, 'GER', true, false],
            'S3 in no subdivision' => [ControllerRating::S3, null, true, false],
            'S1 in the subdivision, rule switched off' => [ControllerRating::S1, 'SCA', false, false],
        ];
    }

    #[DataProvider('usersWithRatings')]
    public function test_a_controller_rating_in_the_subdivision_gives_hub_wide_access(ControllerRating $rating, ?string $subdivision, bool $ruleOn, bool $isController): void
    {
        $this->useControllerRule('SCA', $ruleOn);
        $member = User::factory()->rated($rating)->create(['subdivision' => $subdivision]);

        $this->assertSame($isController, $member->can('staff', $this->eventIn($this->sweden)));
        $this->assertSame($isController, app(Controllers::class)->controllersFor($this->eventIn($this->sweden))->whereKey($member->id)->exists());
    }

    public function test_access_by_rating_follows_the_users_details_the_moment_they_change(): void
    {
        $this->useControllerRule('SCA');
        $member = User::factory()->rated(ControllerRating::S2)->create(['subdivision' => 'SCA']);
        $controllers = app(Controllers::class);

        $this->assertTrue($controllers->ruleApplies($member));

        $member->update(['subdivision' => 'GER']);
        $this->assertFalse($controllers->ruleApplies($member));
    }

    public function test_access_by_rating_needs_a_subdivision_and_steps_aside_for_an_integration(): void
    {
        $this->useControllerRule(null);
        $member = User::factory()->rated(ControllerRating::S2)->create(['subdivision' => 'SCA']);
        $this->assertFalse(app(Controllers::class)->ruleApplies($member));

        $this->useControllerRule('SCA');
        $this->switchSourceOn();
        $this->assertFalse(app(Controllers::class)->ruleApplies($member));
    }

    public function test_access_by_rating_keeps_deciding_until_an_integration_switched_on_has_decided(): void
    {
        $this->useControllerRule('SCA');
        $member = User::factory()->rated(ControllerRating::S2)->create(['subdivision' => 'SCA']);
        FakeRosterSync::$decided = false;
        $this->switchSourceOn();

        $this->assertTrue(app(Controllers::class)->ruleApplies($member));

        FakeRosterSync::$decided = true;
        $this->assertFalse(app(Controllers::class)->ruleApplies($member));
    }

    public function test_administrators_may_staff_every_event(): void
    {
        $admin = User::factory()->admin()->create();

        $this->assertTrue($admin->can('staff', $this->eventIn($this->sweden)));
        $this->assertTrue(app(Controllers::class)->controllersFor($this->eventIn($this->sweden))->whereKey($admin->id)->exists());
    }

    public function test_access_in_one_fir_only_covers_that_firs_events_and_hub_wide_access_covers_every_fir(): void
    {
        $here = User::factory()->controller(fir: $this->copenhagen)->create();
        $hubWide = User::factory()->controller()->create();
        $copenhagenEvent = $this->eventIn($this->copenhagen);
        $swedishEvent = $this->eventIn($this->sweden);

        $this->assertTrue($here->can('staff', $copenhagenEvent));
        $this->assertFalse($here->can('staff', $swedishEvent));
        $this->assertTrue($hubWide->can('staff', $swedishEvent));
        $this->assertEqualsCanonicalizing([$hubWide->id], app(Controllers::class)->controllersFor($swedishEvent)->pluck('id')->all());
    }

    public function test_no_role_lets_someone_staff_events(): void
    {
        $this->assertNotContains('book-positions', array_map(fn (Permission $permission) => $permission->value, Permission::cases()));
        $this->assertFalse(Role::query()->where('name', 'Controller')->exists());

        $this->travelTo(Carbon::parse('2026-11-01 12:00', 'UTC'));
        $event = Event::factory()->withShifts()->create([
            'starts_at' => Carbon::parse('2026-11-10 16:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-11-10 20:00', 'UTC'),
        ]);
        $shift = $event->positions()->create(['callsign' => 'EKCH_TWR'])->shifts()->create(['starts_offset' => 0, 'ends_offset' => 120]);
        $occurrence = $event->occurrences()->sole();

        $this->actingAs(User::factory()->staff()->create())
            ->post("/occurrences/{$occurrence->id}/shifts/{$shift->id}/booking")
            ->assertForbidden();

        $this->actingAs(User::factory()->controller()->create())
            ->post("/occurrences/{$occurrence->id}/shifts/{$shift->id}/booking")
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $occurrence->bookings()->count());
    }

    public function test_while_an_integration_is_in_charge_signing_in_brings_the_users_automatic_access_up_to_date(): void
    {
        $this->useControllerRule('SCA');
        $this->switchSourceOn();
        FakeRosterSync::$roster = [1000002];

        $this->signIn(1000001, ControllerRating::S2, 'SCA');
        $this->signIn(1000002, ControllerRating::OBS, 'GER');

        $this->assertFalse(User::query()->findOrFail(1000001)->controllerGrants()->exists());
        $this->assertSame(ControllerGrantOrigin::Source, User::query()->findOrFail(1000002)->controllerGrants()->sole()->origin);
    }

    public function test_an_integration_owns_all_automatic_access_but_never_touches_manual_access(): void
    {
        $byHand = ControllerGrant::factory()->in($this->copenhagen)->create();
        $fromEarlierSource = ControllerGrant::factory()->fromSource()->create();
        $controllers = app(Controllers::class);

        $plan = $controllers->planSourceGrants(collect([['user' => $byHand->user, 'fir' => $this->copenhagen], ['user' => $byHand->user, 'fir' => $this->sweden]]));
        $this->assertSame([1, 1], $controllers->applySourceGrants($plan));

        $this->assertModelMissing($fromEarlierSource);
        $this->assertSame(ControllerGrantOrigin::Hand, $byHand->fresh()->origin);
        $this->assertSame(ControllerGrantOrigin::Source, $byHand->user->controllerGrants()->where('fir_id', $this->sweden->id)->sole()->origin);
    }

    public function test_switching_the_integration_off_makes_its_access_manual_and_access_by_rating_takes_over(): void
    {
        Queue::fake();
        $this->useControllerRule('SCA');
        $this->switchSourceOn();
        $fromSource = ControllerGrant::factory()->fromSource()->in($this->copenhagen)->create();
        $byRule = User::factory()->rated(ControllerRating::S2)->create(['subdivision' => 'SCA']);
        $this->assertFalse(app(Controllers::class)->ruleApplies($byRule));

        $this->actingAs(User::factory()->admin()->create())
            ->put('/admin/integrations/fake', [
                'enabled' => true,
                'features' => [],
                'removal_limit' => 25,
                'settings' => ['url' => 'https://fake.example', 'token' => ''],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(ControllerGrantOrigin::Hand, $fromSource->fresh()->origin);
        $this->assertTrue(app(Controllers::class)->ruleApplies($byRule));
    }

    public function test_someone_managing_users_in_a_fir_can_give_manual_access_there(): void
    {
        $manager = $this->userManager($this->copenhagen);
        $visitor = User::factory()->create();

        $this->actingAs($manager)->post("/admin/users/{$visitor->id}/controller-grants", ['fir_id' => $this->copenhagen->id])
            ->assertRedirect("/admin/users/{$visitor->id}")
            ->assertSessionHasNoErrors();
        $this->assertTrue($visitor->fresh()->can('staff', $this->eventIn($this->copenhagen)));

        $this->actingAs($manager)->post("/admin/users/{$visitor->id}/controller-grants", ['fir_id' => $this->copenhagen->id])
            ->assertSessionHasErrors(['controller' => "{$visitor->name} already has Controller Access in EKDK."]);

        $grant = $visitor->controllerGrants()->sole();
        $this->actingAs($manager)->delete("/admin/users/{$visitor->id}/controller-grants/{$grant->id}")
            ->assertRedirect("/admin/users/{$visitor->id}")
            ->assertSessionHasNoErrors();
        $this->assertModelMissing($grant);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function placesOutsideTheirFir(): array
    {
        return [
            'another FIR' => ['ESAA', 'You can only give or take away Controller Access in FIRs where you manage users.'],
            'Hub-wide' => ['hub', 'You can only give or take away Hub-wide Controller Access if you manage users Hub-wide.'],
        ];
    }

    #[DataProvider('placesOutsideTheirFir')]
    public function test_giving_controller_access_where_they_dont_manage_users_is_forbidden_with_a_message(string $place, string $message): void
    {
        $manager = $this->userManager($this->copenhagen);
        $fir = $place === 'ESAA' ? $this->sweden : null;
        $visitor = User::factory()->create();

        $this->actingAs($manager)->postJson("/admin/users/{$visitor->id}/controller-grants", ['fir_id' => $fir?->id])
            ->assertForbidden()
            ->assertJson(['message' => $message]);
        $this->assertFalse($visitor->controllerGrants()->exists());

        $grant = ControllerGrant::factory()->create(['fir_id' => $fir?->id]);
        $this->actingAs($manager)->deleteJson("/admin/users/{$grant->user_id}/controller-grants/{$grant->id}")
            ->assertForbidden()
            ->assertJson(['message' => $message]);
        $this->assertModelExists($grant);
    }

    public function test_administrators_can_give_anyone_controller_access_anywhere_and_take_it_away(): void
    {
        $admin = User::factory()->admin()->create();
        $visitor = User::factory()->create();

        foreach ([$this->sweden->id, null] as $firId) {
            $this->actingAs($admin)->post("/admin/users/{$visitor->id}/controller-grants", ['fir_id' => $firId])->assertSessionHasNoErrors();
        }
        $this->assertEqualsCanonicalizing([$this->sweden->id, null], $visitor->controllerGrants()->pluck('fir_id')->all());

        foreach ($visitor->controllerGrants as $grant) {
            $this->actingAs($admin)->delete("/admin/users/{$visitor->id}/controller-grants/{$grant->id}")->assertSessionHasNoErrors();
            $this->assertModelMissing($grant);
        }
    }

    public function test_access_held_already_and_automatic_access_are_form_errors_even_for_administrators(): void
    {
        $this->switchSourceOn();
        $admin = User::factory()->admin()->create();
        $byHand = ControllerGrant::factory()->in($this->copenhagen)->create();
        $fromSource = ControllerGrant::factory()->fromSource()->create();

        $this->actingAs($admin)->post("/admin/users/{$byHand->user_id}/controller-grants", ['fir_id' => $this->copenhagen->id])
            ->assertSessionHasErrors(['controller' => "{$byHand->user->name} already has Controller Access in EKDK."]);
        $this->assertSame(1, $byHand->user->controllerGrants()->count());

        $this->actingAs($admin)->delete("/admin/users/{$fromSource->user_id}/controller-grants/{$fromSource->id}")
            ->assertSessionHasErrors(['controller' => "{$fromSource->user->name} has automatic Controller Access Hub-wide from Fake System roster sync, so it can’t be removed here."]);
        $this->assertModelExists($fromSource);
    }

    public function test_the_user_page_shows_where_someone_has_controller_access(): void
    {
        $this->useControllerRule('SCA');
        $member = User::factory()->rated(ControllerRating::S2)->create(['subdivision' => 'SCA']);
        ControllerGrant::factory()->for($member)->in($this->copenhagen)->create();

        $this->actingAs(User::factory()->admin()->create())->get("/admin/users/{$member->id}")->assertInertia(fn (Assert $page) => $page
            ->where('controller.byRule', true)
            ->where('controller.grants.0.fir.icao', 'EKDK')
            ->where('controller.grants.0.canRemove', true)
            ->where('controller.grantableIn', [null, $this->copenhagen->id, $this->sweden->id])
            ->where('user.roles', ['Controller', 'Controller · EKDK'])
        );
    }

    /**
     * Who views Kim's page, where they're offered to give Kim manual Controller Access (Hub-wide as
     * null, then FIRs by ICAO) and which of Kim's Controller Access they may take away.
     *
     * Kim has manual Controller Access Hub-wide and in EKDK, and automatic Controller Access in
     * ESAA.
     *
     * @return array<string, array{string, list<string|null>, array<string, bool>}>
     */
    public static function controllerGrantViewers(): array
    {
        return [
            'Administrator' => ['administrator', [null, 'EKDK', 'ESAA'], ['Hub-wide' => true, 'EKDK' => true, 'ESAA' => false]],
            'Hub-wide user manager' => ['hub-user-manager', [null, 'EKDK', 'ESAA'], ['Hub-wide' => true, 'EKDK' => true, 'ESAA' => false]],
            'EKDK user manager' => ['ekdk-user-manager', ['EKDK'], ['Hub-wide' => false, 'EKDK' => true, 'ESAA' => false]],
        ];
    }

    /**
     * @param  string  $viewer  Who views Kim's page, as named in controllerGrantViewers().
     * @param  list<string|null>  $offered
     * @param  array<string, bool>  $removable
     */
    #[DataProvider('controllerGrantViewers')]
    public function test_the_user_page_offers_controller_access_where_the_viewer_may_give_it_and_removes_what_they_may_take_away(string $viewer, array $offered, array $removable): void
    {
        $this->switchSourceOn();
        $actor = match ($viewer) {
            'administrator' => User::factory()->admin()->create(),
            'hub-user-manager' => $this->userManager(),
            'ekdk-user-manager' => $this->userManager($this->copenhagen),
        };
        $kim = User::factory()->create();
        ControllerGrant::factory()->for($kim)->create();
        ControllerGrant::factory()->for($kim)->in($this->copenhagen)->create();
        ControllerGrant::factory()->for($kim)->in($this->sweden)->fromSource()->create();
        $icaos = [$this->copenhagen->id => 'EKDK', $this->sweden->id => 'ESAA'];

        $this->actingAs($actor)->get("/admin/users/{$kim->id}")->assertInertia(fn (Assert $page) => $page
            ->where('controller.grantableIn', fn ($places) => collect($places)->map(fn (?int $fir) => $fir === null ? null : $icaos[$fir])->all() === $offered)
            ->where('controller.grants', fn ($grants) => collect($grants)
                ->mapWithKeys(fn (array $grant) => [$grant['fir']['icao'] ?? 'Hub-wide' => $grant['canRemove']])
                ->all() === $removable)
        );
    }

    public function test_the_settings_page_warns_how_many_would_lose_controller_access_without_the_rule_for_ratings(): void
    {
        $this->useControllerRule('SCA');
        User::factory()->rated(ControllerRating::S2)->count(2)->create(['subdivision' => 'SCA']);
        // With stored Controller Access too, so switching the rule off leaves them able to staff.
        User::factory()->controller()->create(['subdivision' => 'SCA']);
        $admin = User::factory()->admin()->create(['subdivision' => 'SCA', 'rating' => ControllerRating::C1]);

        $this->actingAs($admin)->get('/admin/settings')->assertInertia(fn (Assert $page) => $page->where('controllersOnlyByRule', 2));

        $this->actingAs($admin)->post('/admin/settings', ['name' => 'Hub', 'subdivision' => 'SCA', 'auto_controller' => false])->assertSessionHasNoErrors();
        $this->assertFalse(app(Controllers::class)->ruleIsInCharge());
    }

    public function test_the_settings_page_says_which_integration_decides(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/settings')->assertInertia(fn (Assert $page) => $page->where('controllerSource', null));

        $this->switchSourceOn();

        $this->actingAs($admin)->get('/admin/settings')->assertInertia(fn (Assert $page) => $page->where('controllerSource', 'Fake System roster sync'));
    }

    private function useControllerRule(?string $subdivision, bool $on = true): void
    {
        $identity = app(VaccIdentity::class);
        $identity->save(['subdivision' => $subdivision]);
        $identity->switchControllerRule($on);
    }

    /**
     * Someone who manages users in the FIR, or Hub-wide without one.
     */
    private function userManager(?Fir $fir = null): User
    {
        return tap(User::factory()->create(), fn (User $user) => app(RoleAssignments::class)
            ->give($user, Role::create(['name' => 'User Manager', 'permissions' => [Permission::ManageUsers->value]]), $fir));
    }

    private function eventIn(Fir $fir): Event
    {
        return Event::factory()->create(['fir_id' => $fir->id]);
    }

    private function switchSourceOn(): void
    {
        IntegrationSetting::query()->create([
            'key' => 'fake',
            'enabled' => true,
            'features' => ['roster'],
            'settings' => ['url' => 'https://fake.example', 'token' => 's3cret-token'],
        ]);
        $this->startNewRequest();
    }

    private function signIn(int $cid, ControllerRating $rating, string $subdivision): void
    {
        $this->signInThroughProvider(self::connectMember($cid, $rating, $subdivision, email: "{$cid}@example.com"), stay: false)->assertRedirect();
    }
}
