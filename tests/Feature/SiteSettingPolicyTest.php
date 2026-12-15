<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Fir;
use App\Models\Role;
use App\Models\SiteSetting;
use App\Models\User;
use App\Policies\SiteSettingPolicy;
use App\Services\Auth\RoleAssignments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SiteSettingPolicyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, bool}>
     */
    public static function holders(): array
    {
        return [
            'Administrator' => ['administrator', true],
            'Hub-wide Event Staff' => ['hub-staff', false],
            'EKDK Event Staff' => ['ekdk-staff', false],
            'Hub-wide vACC Staff' => ['hub-vacc', false],
            'Hub-wide user manager' => ['hub-manager', false],
            'EKDK user manager' => ['ekdk-manager', false],
            'pilot' => ['pilot', false],
        ];
    }

    #[DataProvider('holders')]
    public function test_only_administrators_may_change_the_site_settings(string $holder, bool $allowed): void
    {
        $ekdk = Fir::factory()->create(['icao' => 'EKDK']);
        $managers = fn () => Role::firstOrCreate(['name' => 'User Manager'], ['permissions' => [Permission::ManageUsers->value]]);

        $user = match ($holder) {
            'administrator' => User::factory()->admin()->create(),
            'hub-staff' => User::factory()->staff()->create(),
            'ekdk-staff' => User::factory()->staff($ekdk)->create(),
            'hub-vacc' => User::factory()->vaccStaff()->create(),
            'hub-manager' => tap(User::factory()->create(), fn (User $user) => app(RoleAssignments::class)->give($user, $managers())),
            'ekdk-manager' => tap(User::factory()->create(), fn (User $user) => app(RoleAssignments::class)->give($user, $managers(), $ekdk)),
            'pilot' => User::factory()->create(),
        };

        $this->assertSame($allowed, Gate::forUser($user)->allows('update', SiteSetting::class));
    }

    public function test_site_settings_are_checked_by_the_site_setting_policy(): void
    {
        $this->assertInstanceOf(SiteSettingPolicy::class, Gate::getPolicyFor(SiteSetting::class));
    }
}
