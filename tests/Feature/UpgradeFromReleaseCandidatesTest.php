<?php

namespace Tests\Feature;

use App\Enums\ControllerGrantOrigin;
use App\Enums\Permission;
use App\Models\ControllerGrant;
use App\Models\Fir;
use App\Models\IntegrationRun;
use App\Models\IntegrationSetting;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Fakes\FakeIntegration;
use Tests\Fakes\FakeRosterSync;
use Tests\TestCase;

/**
 * A database made by a 2.0 release candidate is brought up to 2.0 by the upgrade migration, and
 * any other database is left as it is.
 */
class UpgradeFromReleaseCandidatesTest extends TestCase
{
    use RefreshDatabase;

    private Fir $copenhagen;

    protected function setUp(): void
    {
        parent::setUp();

        config(['integrations.registered' => [FakeIntegration::class], 'integrations.settings' => []]);
        FakeRosterSync::$decided = true;

        $this->copenhagen = Fir::factory()->create(['icao' => 'EKDK']);
    }

    public function test_accounts_and_everything_referencing_them_are_keyed_by_cid(): void
    {
        $this->makeReleaseCandidateSchema();
        $this->insertReleaseCandidateAccount(1, 1000001);
        $this->insertReleaseCandidateAccount(2, 1000002);
        $eventStaff = Role::findByName('Event Staff');
        DB::table('role_assignments')->insert(['user_id' => 2, 'role_id' => $eventStaff->id, 'fir_id' => $this->copenhagen->id]);
        $run = IntegrationRun::factory()->create(['approved_by' => 1]);
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => 1, 'payload' => '', 'last_activity' => time()]);

        $this->upgrade();

        $this->assertFalse(Schema::hasColumn('users', 'vatsim_cid'));
        $this->assertEqualsCanonicalizing([1000001, 1000002], User::query()->pluck('id')->all());
        $this->assertTrue(User::query()->findOrFail(1000002)->roleAssignments()->where('role_id', $eventStaff->id)->exists());
        $this->assertSame(1000001, $run->fresh()->approved_by);
        $this->assertDatabaseEmpty('sessions');

        User::query()->findOrFail(1000002)->delete();
        $this->assertDatabaseMissing('role_assignments', ['role_id' => $eventStaff->id]);
    }

    public function test_controller_roles_given_by_an_admin_become_hand_grants_and_those_of_the_rule_are_dropped(): void
    {
        $this->makeReleaseCandidateSchema();
        $controller = $this->insertControllerRole();
        $this->insertReleaseCandidateAccount(1, 1000001);
        $this->insertReleaseCandidateAccount(2, 1000002);
        DB::table('role_assignments')->insert([
            ['user_id' => 1, 'role_id' => $controller, 'fir_id' => $this->copenhagen->id, 'source' => 'manual'],
            ['user_id' => 2, 'role_id' => $controller, 'fir_id' => null, 'source' => 'automatic'],
        ]);

        $this->upgrade();

        $grant = ControllerGrant::query()->sole();
        $this->assertSame([1000001, $this->copenhagen->id, ControllerGrantOrigin::Hand], [$grant->user_id, $grant->fir_id, $grant->origin]);
        $this->assertDatabaseMissing('roles', ['name' => 'Controller']);
        $this->assertDatabaseEmpty('role_assignments');
    }

    public function test_controller_roles_given_automatically_become_source_grants_while_a_controller_source_is_in_charge(): void
    {
        IntegrationSetting::query()->create(['key' => 'fake', 'enabled' => true, 'features' => ['roster'], 'settings' => []]);
        $this->makeReleaseCandidateSchema();
        $controller = $this->insertControllerRole();
        $this->insertReleaseCandidateAccount(1, 1000001);
        DB::table('role_assignments')->insert(['user_id' => 1, 'role_id' => $controller, 'fir_id' => null, 'source' => 'automatic']);

        $this->upgrade();

        $grant = ControllerGrant::query()->sole();
        $this->assertSame([1000001, null, ControllerGrantOrigin::Source], [$grant->user_id, $grant->fir_id, $grant->origin]);
    }

    public function test_controller_roles_given_automatically_are_dropped_while_the_controller_source_has_not_decided(): void
    {
        IntegrationSetting::query()->create(['key' => 'fake', 'enabled' => true, 'features' => ['roster'], 'settings' => []]);
        FakeRosterSync::$decided = false;
        $this->makeReleaseCandidateSchema();
        $controller = $this->insertControllerRole();
        $this->insertReleaseCandidateAccount(1, 1000001);
        DB::table('role_assignments')->insert(['user_id' => 1, 'role_id' => $controller, 'fir_id' => null, 'source' => 'automatic']);

        $this->upgrade();

        $this->assertDatabaseEmpty('controller_grants');
    }

    public function test_an_upgrade_stopped_part_way_is_finished_when_it_runs_again(): void
    {
        $this->makeReleaseCandidateSchema();
        $this->insertReleaseCandidateAccount(1, 1000001);
        $this->insertReleaseCandidateAccount(2, 1000002);
        $eventStaff = Role::findByName('Event Staff');
        DB::table('role_assignments')->insert(['user_id' => 2, 'role_id' => $eventStaff->id, 'fir_id' => null]);
        $run = IntegrationRun::factory()->create(['approved_by' => 1]);
        Schema::table('role_assignments', fn (Blueprint $table) => $table->dropForeign(['user_id']));
        DB::table('role_assignments')->update(['user_id' => 1000002]);

        $this->upgrade();

        $this->assertTrue(User::query()->findOrFail(1000002)->roleAssignments()->where('role_id', $eventStaff->id)->exists());
        $this->assertSame(1000001, $run->fresh()->approved_by);

        User::query()->findOrFail(1000002)->delete();
        $this->assertDatabaseMissing('role_assignments', ['role_id' => $eventStaff->id]);
    }

    public function test_accounts_are_left_alone_when_a_cid_is_also_another_accounts_id(): void
    {
        $this->makeReleaseCandidateSchema();
        $this->insertReleaseCandidateAccount(1, 1000001);
        $this->insertReleaseCandidateAccount(1000001, 1000002);

        try {
            $this->upgrade();
            $this->fail('The upgrade went ahead.');
        } catch (RuntimeException) {
            $this->assertTrue(Schema::hasColumn('users', 'vatsim_cid'));
            $this->assertEqualsCanonicalizing([1, 1000001], User::query()->pluck('id')->all());
        }
    }

    public function test_the_assignment_source_and_the_book_positions_permission_are_removed(): void
    {
        $this->makeReleaseCandidateSchema();
        DB::table('roles')->where('name', 'Event Staff')->update(['permissions' => json_encode(['manage-events', 'book-positions'])]);

        $this->upgrade();

        $this->assertFalse(Schema::hasColumn('role_assignments', 'source'));
        $this->assertEquals(collect([Permission::ManageEvents]), Role::findByName('Event Staff')->permissions);
    }

    public function test_a_2_0_database_is_left_as_it_is(): void
    {
        $user = User::factory()->controller(fir: $this->copenhagen)->admin()->create();
        $custom = Role::query()->create(['name' => 'Controller', 'permissions' => [Permission::ViewEvents]]);
        $user->roleAssignments()->create(['role_id' => $custom->id]);
        $roles = DB::table('roles')->get();

        $this->upgrade();

        $this->assertSame([$user->id], User::query()->pluck('id')->all());
        $this->assertSame(ControllerGrantOrigin::Hand, ControllerGrant::query()->sole()->origin);
        $this->assertEquals($roles, DB::table('roles')->get());
        $this->assertSame(2, $user->roleAssignments()->count());
    }

    /**
     * Gives the 2.0 schema the release candidates' columns: the CID beside a surrogate id, and who
     * gave each role assignment.
     */
    private function makeReleaseCandidateSchema(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->unsignedInteger('vatsim_cid')->nullable()->unique());
        Schema::table('role_assignments', fn (Blueprint $table) => $table->string('source', 10)->default('manual'));
    }

    private function insertReleaseCandidateAccount(int $id, int $cid): void
    {
        DB::table('users')->insert(['id' => $id, 'vatsim_cid' => $cid, 'name' => "Member {$cid}"]);
    }

    private function insertControllerRole(): int
    {
        return DB::table('roles')->insertGetId(['name' => 'Controller', 'permissions' => json_encode(['book-positions'])]);
    }

    private function upgrade(): void
    {
        $migration = require database_path('migrations/2026_12_12_110849_upgrade_release_candidate_databases.php');

        $migration->up();
    }
}
