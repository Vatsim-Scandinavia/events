<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Event;
use App\Models\Fir;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\RoleAssignments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A list never shows a record its own page refuses, nor hides one it allows: each list filter
 * agrees with the policy that guards the record.
 */
class ListFiltersMatchPoliciesTest extends TestCase
{
    use RefreshDatabase;

    private Fir $ekdk;

    private Fir $esaa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ekdk = Fir::factory()->create(['icao' => 'EKDK']);
        $this->esaa = Fir::factory()->create(['icao' => 'ESAA']);
    }

    /**
     * Each viewer is listed with the FIRs whose Drafts they see and whether they may list users.
     *
     * @return array<string, array{string, list<string>, bool}>
     */
    public static function viewers(): array
    {
        return [
            'pilot' => ['pilot', [], false],
            'Hub-wide Controller' => ['hub-controller', [], false],
            'EKDK Controller' => ['ekdk-controller', [], false],
            'Hub-wide Event Staff' => ['hub-staff', ['EKDK', 'ESAA'], false],
            'EKDK Event Staff' => ['ekdk-staff', ['EKDK'], false],
            'Hub-wide vACC Staff' => ['hub-vacc', ['EKDK', 'ESAA'], false],
            'EKDK vACC Staff' => ['ekdk-vacc', ['EKDK'], false],
            'Hub-wide user manager' => ['hub-manager', [], true],
            'EKDK user manager' => ['ekdk-manager', [], true],
            'Administrator' => ['administrator', ['EKDK', 'ESAA'], true],
        ];
    }

    /**
     * The events list is also open to Visitors, who see no Drafts.
     *
     * @return array<string, array{string|null, list<string>, bool}>
     */
    public static function eventViewers(): array
    {
        return ['Visitor' => [null, [], false], ...self::viewers()];
    }

    /**
     * @param  string|null  $viewer
     * @param  list<string>  $seesDraftsIn
     * @param  bool  $listsUsers
     * @return void
     */
    #[DataProvider('eventViewers')]
    public function test_the_draft_filter_shows_exactly_the_events_the_view_policy_allows(?string $viewer, array $seesDraftsIn, bool $listsUsers): void
    {
        $user = $viewer === null ? null : $this->viewer($viewer);

        foreach ([$this->ekdk, $this->esaa] as $fir) {
            Event::factory()->for($fir)->create();
            Event::factory()->for($fir)->draft()->create();
        }

        $listed = Event::query()->visibleTo($user)->with('fir')->orderBy('id')->get();
        $viewable = Event::query()->orderBy('id')->get()
            ->filter(fn (Event $event) => Gate::forUser($user)->allows('view', $event));

        $this->assertSame($viewable->pluck('id')->values()->all(), $listed->pluck('id')->all());
        $this->assertSame($seesDraftsIn, $listed->filter->isDraft()->map(fn (Event $event) => $event->fir->icao)->values()->all());
    }

    /**
     * @param  string  $viewer
     * @param  list<string>  $seesDraftsIn
     * @param  bool  $listsUsers
     * @return void
     */
    #[DataProvider('viewers')]
    public function test_the_user_list_shows_exactly_the_users_the_view_policy_allows_in_every_fir(string $viewer, array $seesDraftsIn, bool $listsUsers): void
    {
        $user = $this->viewer($viewer);
        User::factory()->create();
        User::factory()->controller()->create();
        User::factory()->staff()->create();
        User::factory()->staff($this->ekdk)->create();
        User::factory()->vaccStaff($this->esaa)->create();

        foreach ([null, $this->ekdk, $this->esaa] as $fir) {
            $listed = $this->listedUserIds($user, $fir);
            $viewable = User::query()->orderBy('id')->get()
                ->filter(fn (User $viewedUser) => $fir === null || $viewedUser->roleAssignments->contains('fir_id', $fir->id))
                ->filter(fn (User $viewedUser) => Gate::forUser($user)->allows('view', $viewedUser))
                ->pluck('id')
                ->values()
                ->all();

            $listing = 'Listing '.($fir->icao ?? 'every FIR');

            $this->assertSame($listsUsers, $listed !== null, $listing);
            $this->assertSame($viewable, $listed ?? [], $listing);
        }
    }

    /**
     * Lists the users the viewer is shown, filtered to those holding a role in the FIR, or null when the list is refused.
     *
     * @param  User  $user
     * @param  Fir|null  $fir
     * @return list<int>|null
     */
    private function listedUserIds(User $user, ?Fir $fir): ?array
    {
        $response = $this->actingAs($user)->get(route('admin.users.index', ['fir' => $fir?->id]));

        if ($response->isForbidden()) {
            return null;
        }

        return collect($response->assertOk()->inertiaProps('users.data'))->pluck('id')->sort()->values()->all();
    }

    /**
     * Creates the viewer named in viewers(), holding their role or Controller Access Hub-wide or in
     * EKDK.
     */
    private function viewer(string $viewer): User
    {
        return match ($viewer) {
            'pilot' => User::factory()->create(),
            'hub-controller' => User::factory()->controller()->create(),
            'ekdk-controller' => User::factory()->controller(fir: $this->ekdk)->create(),
            'hub-staff' => User::factory()->staff()->create(),
            'ekdk-staff' => User::factory()->staff($this->ekdk)->create(),
            'hub-vacc' => User::factory()->vaccStaff()->create(),
            'ekdk-vacc' => User::factory()->vaccStaff($this->ekdk)->create(),
            'hub-manager' => $this->userManager(),
            'ekdk-manager' => $this->userManager($this->ekdk),
            'administrator' => User::factory()->admin()->create(),
        };
    }

    /**
     * Creates someone who manages users Hub-wide, or only in the given FIR.
     */
    private function userManager(?Fir $fir = null): User
    {
        $managers = Role::firstOrCreate(['name' => 'User Manager'], ['permissions' => [Permission::ManageUsers->value]]);

        return tap(User::factory()->create(), fn (User $user) => app(RoleAssignments::class)->give($user, $managers, $fir));
    }
}
