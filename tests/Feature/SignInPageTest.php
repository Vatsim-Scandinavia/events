<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SignInPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_sign_in_page_and_land_where_they_were_going(): void
    {
        $this->get('/profile')->assertRedirect('/sign-in');

        $this->get('/sign-in')->assertInertia(fn (Assert $page) => $page
            ->component('Auth/SignIn')
            ->where('providers', [['label' => 'Sign in with VATSIM', 'url' => '/auth/vatsim']])
            ->where('returnTo', null));
    }

    public function test_it_offers_every_provider_that_is_set_up(): void
    {
        config(['services.handover.client_id' => 'client-id', 'services.handover.client_secret' => 'client-secret']);

        $this->get('/sign-in')->assertInertia(fn (Assert $page) => $page
            ->where('providers', [
                ['label' => 'Sign in with VATSIM', 'url' => '/auth/vatsim'],
                ['label' => 'Sign in with VATSIM Scandinavia', 'url' => '/auth/handover'],
            ])
            ->where('auth.signIn.label', 'Sign in'));
    }

    public function test_with_only_handover_set_up_only_handover_is_offered(): void
    {
        config(['services.vatsim.client_id' => null, 'services.handover.client_id' => 'client-id', 'services.handover.client_secret' => 'client-secret']);

        $this->get('/sign-in')->assertInertia(fn (Assert $page) => $page
            ->where('providers', [['label' => 'Sign in with VATSIM Scandinavia', 'url' => '/auth/handover']])
            ->where('auth.signIn.label', 'Sign in with VATSIM Scandinavia'));
    }

    public function test_with_no_provider_set_up_none_is_offered(): void
    {
        config(['services.vatsim.client_id' => null]);

        $this->get('/sign-in')->assertInertia(fn (Assert $page) => $page->where('providers', []));
    }

    public function test_the_page_carries_a_return_path_on_this_site_and_drops_any_other(): void
    {
        $this->get('/sign-in?return='.urlencode('/events/15'))->assertInertia(fn (Assert $page) => $page->where('returnTo', '/events/15'));
        $this->get('/sign-in?return='.urlencode('//evil.example'))->assertInertia(fn (Assert $page) => $page->where('returnTo', null));
    }

    public function test_signed_in_people_do_not_see_it(): void
    {
        $this->actingAs(User::factory()->create())->get('/sign-in')->assertRedirect('/');
    }

    public function test_locally_a_sandbox_account_signs_in_with_one_click_and_returns_where_they_were(): void
    {
        $user = User::factory()->create(['id' => 10000004]);
        $this->app->detectEnvironment(fn () => 'local');

        $this->get('/sign-in')->assertInertia(fn (Assert $page) => $page->where('environment', 'local'));
        // CSRF checks only skip themselves in the testing environment, so send a valid token.
        $this->withSession(['_token' => 'token'])
            ->post('/laravel-login-link-login', ['_token' => 'token', 'key' => 10000004, 'redirect_url' => '/events/15'])
            ->assertRedirect('/events/15');

        $this->assertAuthenticatedAs($user);
    }

    public function test_dev_sign_in_never_creates_an_account(): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        $this->withSession(['_token' => 'token'])->post('/laravel-login-link-login', ['_token' => 'token', 'key' => 10000004])->assertServerError();

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }

    #[TestWith(['production'])]
    #[TestWith(['staging'])]
    #[TestWith(['testing'])]
    #[TestWith(['anything-else'])]
    public function test_dev_sign_in_is_refused_outside_local_development(string $environment): void
    {
        User::factory()->create(['id' => 10000001]);
        $this->app->detectEnvironment(fn () => $environment);

        $this->get('/sign-in')->assertInertia(fn (Assert $page) => $page->where('environment', $environment));
        // CSRF checks only skip themselves in the testing environment, so send a valid token.
        $this->withSession(['_token' => 'token'])->post('/laravel-login-link-login', ['_token' => 'token', 'key' => 10000001])->assertServerError();
        $this->assertGuest();
    }
}
