<?php

namespace Tests\Feature;

use App\Enums\ControllerRating;
use App\Enums\NameDisplay;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\Concerns\SignsInThroughTheProvider;
use Tests\TestCase;

class SignInTest extends TestCase
{
    use RefreshDatabase;
    use SignsInThroughTheProvider;

    #[TestWith(['vatsim', 'https://auth.vatsim.net', 'handover'])]
    #[TestWith(['handover', 'https://handover.vatsim-scandinavia.org', 'vatsim'])]
    public function test_only_a_provider_that_is_set_up_answers(string $setUp, string $server, string $other): void
    {
        $this->setUpSignInProvider($setUp);
        config(["services.{$other}.client_id" => null]);

        $this->assertStringStartsWith("{$server}/oauth/authorize?", $this->get("/auth/{$setUp}")->headers->get('Location'));
        $this->get("/auth/{$other}")->assertNotFound();
        $this->get("/auth/{$other}/callback?code=code&state=state")->assertNotFound();
        $this->get('/auth/unknown')->assertNotFound();
    }

    public function test_a_provider_without_a_secret_is_not_set_up(): void
    {
        config(['services.vatsim.client_secret' => null]);

        $this->get('/auth/vatsim')->assertNotFound();
    }

    #[TestWith(['vatsim', 'https://auth-dev.vatsim.net/', 'https://auth-dev.vatsim.net', 'full_name vatsim_details email'])]
    #[TestWith(['handover', 'https://handover.example.org/', 'https://handover.example.org', null])]
    public function test_sign_in_asks_the_providers_server_for_what_we_need_with_state_and_pkce(string $provider, string $baseUrl, string $server, ?string $requiredScopes): void
    {
        $this->setUpSignInProvider($provider);
        config(["services.{$provider}.base_url" => $baseUrl]);

        $location = $this->get("/auth/{$provider}")->assertRedirect()->headers->get('Location');

        $this->assertStringStartsWith("{$server}/oauth/authorize?", $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('client-id', $query['client_id']);
        $this->assertSame('full_name vatsim_details email', $query['scope']);
        $this->assertSame(url("/auth/{$provider}/callback"), $query['redirect_uri']);
        $this->assertSame(session('state'), $query['state']);
        $this->assertSame('S256', $query['code_challenge_method']);
        // Connect lets VATSIM members untick scopes unless they're required; Handover requires them
        // itself.
        $this->assertSame($requiredScopes, $query['required_scopes'] ?? null);
        $this->assertArrayNotHasKey('prompt', $query);
    }

    #[TestWith(['vatsim'])]
    #[TestWith(['handover'])]
    public function test_first_sign_in_creates_the_user_from_their_vatsim_details(string $provider): void
    {
        $this->signInThroughProvider(self::connectMember(1234567, ControllerRating::S2, 'SCA', name: 'Mary Ann Controller', firstName: 'Mary Ann', email: 'jane@example.com'), provider: $provider)
            ->assertRedirect('/');

        $user = User::query()->sole();
        $this->assertSame([1234567, 'Mary Ann Controller', 'Mary Ann', 'jane@example.com', ControllerRating::S2, 'SCA'], [$user->id, $user->name, $user->first_name, $user->email, $user->rating, $user->subdivision]);
        // Others see only the first name until they choose otherwise.
        $this->assertSame(NameDisplay::FirstName, $user->name_display);
        $this->assertAuthenticatedAs($user);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/oauth/token') && $request['code'] === 'the-code' && strlen($request['code_verifier']) === 96);
    }

    public function test_handover_sends_the_cid_as_a_number(): void
    {
        $this->signInThroughProvider([...self::connectMember(1234567), 'cid' => 1234567], provider: 'handover')->assertRedirect('/');

        $this->assertSame(1234567, User::query()->sole()->id);
    }

    public function test_the_same_cid_through_either_provider_lands_on_the_same_user(): void
    {
        $this->signInThroughProvider(self::connectMember(1234567, name: 'Through Connect'), stay: false);
        $this->signInThroughProvider(self::connectMember(1234567, name: 'Through Handover'), provider: 'handover');

        $user = User::query()->sole();
        $this->assertSame('Through Handover', $user->name);
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_first_sign_in_that_loses_the_race_to_create_the_user_signs_in_to_the_one_that_won(): void
    {
        // Another session's first sign-in for the same CID creates the User just after this one
        // looked it up.
        $otherSessionSignedIn = false;
        DB::listen(function (QueryExecuted $query) use (&$otherSessionSignedIn): void {
            if ($otherSessionSignedIn || ! str_starts_with($query->sql, 'select') || ! in_array(1234567, $query->bindings, true)) {
                return;
            }

            $otherSessionSignedIn = true;
            DB::table('users')->insert(['id' => 1234567, 'name' => 'Other Session', 'rating' => ControllerRating::S1->value]);
        });

        $this->signInThroughProvider(self::connectMember(1234567, ControllerRating::S2, name: 'This Session'))->assertRedirect('/');

        $this->assertTrue($otherSessionSignedIn);
        $user = User::query()->sole();
        $this->assertSame([1234567, 'This Session', ControllerRating::S2], [$user->id, $user->name, $user->rating]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_every_sign_in_brings_the_user_up_to_date_and_sends_them_where_they_were_going(): void
    {
        $user = User::factory()->create(['id' => 1234567, 'name' => 'Old Name', 'rating' => ControllerRating::S1, 'subdivision' => 'SCA']);

        $this->get('/admin/users')->assertRedirect('/sign-in');
        $this->signInThroughProvider(self::connectMember(1234567, ControllerRating::C1, null, name: 'New Name'))->assertRedirect('/admin/users');

        $this->assertSame(1, User::query()->count());
        $user->refresh();
        $this->assertSame(['New Name', ControllerRating::C1, null], [$user->name, $user->rating, $user->subdivision]);
    }

    public function test_a_rating_the_hub_does_not_know_keeps_the_one_it_has(): void
    {
        User::factory()->rated(ControllerRating::S3)->create(['id' => 1234567]);
        $member = self::connectMember(1234567);
        $member['vatsim']['rating']['id'] = 99;

        $this->signInThroughProvider($member)->assertRedirect('/');

        $this->assertSame(ControllerRating::S3, User::query()->sole()->rating);
    }

    public function test_signing_in_from_a_page_returns_you_to_it(): void
    {
        $this->signInThroughProvider(self::connectMember(1234567), returnTo: '/events/15?occurrence=3')->assertRedirect('/events/15?occurrence=3');
    }

    #[TestWith(['https://evil.example/phish'])]
    #[TestWith(['//evil.example/phish'])]
    #[TestWith(['/\\evil.example/phish'])]
    #[TestWith(["/\t/evil.example/phish"])]
    #[TestWith(["/events\n/15"])]
    #[TestWith(["/events\x00/15"])]
    #[TestWith(["/events\x7F/15"])]
    public function test_a_return_address_off_this_site_or_with_control_characters_is_ignored(string $returnTo): void
    {
        $this->signInThroughProvider(self::connectMember(1234567), returnTo: $returnTo)->assertRedirect('/');
    }

    #[TestWith(['vatsim'])]
    #[TestWith(['handover'])]
    public function test_cancelling_at_the_provider_lands_back_on_the_sign_in_page(string $provider): void
    {
        Exceptions::fake();
        Http::fake();
        $this->setUpSignInProvider($provider);

        $this->get("/auth/{$provider}");
        $this->get("/auth/{$provider}/callback?error=access_denied&state=".session('state'))
            ->assertRedirect('/sign-in')
            ->assertSessionHasErrors(['signIn' => 'Sign-in didn’t complete. Please try again.']);

        $this->assertGuest();
        Http::assertNothingSent();
        Exceptions::assertNothingReported();
    }

    public function test_a_callback_whose_state_does_not_match_fails(): void
    {
        Exceptions::fake();
        Http::fake();
        $this->get('/auth/vatsim');
        $state = session('state');

        $this->get('/auth/vatsim/callback?code=code&state=forged')
            ->assertRedirect('/sign-in')
            ->assertSessionHasErrors(['signIn' => 'Sign-in didn’t complete. Please try again.']);
        // The state is used once: the right one doesn't work after a wrong one either.
        $this->get("/auth/vatsim/callback?code=code&state={$state}")->assertSessionHasErrors('signIn');

        $this->assertGuest();
        Http::assertNothingSent();
        Exceptions::assertNothingReported();
    }

    public function test_a_provider_that_fails_is_reported_without_any_secrets(): void
    {
        Exceptions::fake();
        $this->providerTokensAnswer(['error' => 'server_error'], 503);

        $this->signInThroughProvider(self::connectMember(1234567))
            ->assertRedirect('/sign-in')
            ->assertSessionHasErrors(['signIn' => 'Sign-in didn’t complete. Please try again.']);

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
        Exceptions::assertReported(fn (RuntimeException $exception) => $exception->getMessage() === 'VATSIM could not complete a sign-in (status: 503, error: server_error).'
            && $exception->getPrevious() === null);
    }

    public function test_a_provider_error_that_is_not_an_oauth_code_is_not_logged(): void
    {
        Exceptions::fake();
        $this->providerTokensAnswer(['error' => "server_error\nforged log line"], 503);

        $this->signInThroughProvider(self::connectMember(1234567))->assertRedirect('/sign-in');

        Exceptions::assertReported(fn (RuntimeException $exception) => $exception->getMessage() === 'VATSIM could not complete a sign-in (status: 503, error: unrecognised).');
    }

    public function test_a_cancelled_tab_does_not_break_a_sign_in_started_in_another(): void
    {
        $this->get('/auth/vatsim');
        $cancelledState = session('state');
        $this->get('/auth/vatsim');

        $this->get("/auth/vatsim/callback?error=access_denied&state={$cancelledState}")->assertRedirect('/sign-in');

        $this->fakeTheProvider();
        $this->providerMember = self::connectMember(1234567);
        $this->get('/auth/vatsim/callback?code=the-code&state='.session('state'))->assertRedirect('/');
        $this->assertAuthenticated();
    }

    public function test_after_a_failure_a_successful_retry_still_lands_where_they_started(): void
    {
        $this->get('/auth/vatsim?return='.urlencode('/events/15'));
        $this->get('/auth/vatsim/callback?error=access_denied')->assertRedirect('/sign-in');

        $this->signInThroughProvider(self::connectMember(1234567))->assertRedirect('/events/15');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function somethingWithheld(): array
    {
        return [
            'no VATSIM details' => ['vatsim', 'vatsim'],
            'no email' => ['vatsim', 'personal.email'],
            'no name' => ['vatsim', 'personal.name_full'],
            'no CID' => ['vatsim', 'cid'],
            'no continuous access' => ['vatsim', 'oauth.token_valid'],
            'no continuous access from Handover' => ['handover', 'oauth.token_valid'],
            // Handover answers a scope it wasn't given with nulls.
            'a null rating from Handover' => ['handover', 'vatsim.rating.id'],
        ];
    }

    #[DataProvider('somethingWithheld')]
    public function test_a_vatsim_member_who_withheld_something_the_hub_needs_is_turned_away(string $provider, string $withheld): void
    {
        Exceptions::fake();
        $member = self::connectMember(1234567);
        data_set($member, $withheld, null);

        $this->signInThroughProvider($member, provider: $provider)
            ->assertRedirect('/sign-in')
            ->assertSessionHasErrors(['signIn' => 'Your Sign-in Provider didn’t share everything the Hub needs. Please allow access to your name, email, VATSIM details and continued access when you sign in.']);

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
        Exceptions::assertNothingReported();
    }

    #[TestWith(['vatsim', false])]
    #[TestWith(['vatsim', 'false'])]
    #[TestWith(['handover', false])]
    #[TestWith(['handover', 'false'])]
    public function test_a_vatsim_member_who_refused_continued_access_is_turned_away(string $provider, bool|string $tokenValid): void
    {
        $member = self::connectMember(1234567);
        data_set($member, 'oauth.token_valid', $tokenValid);

        $this->signInThroughProvider($member, provider: $provider)
            ->assertRedirect('/sign-in')
            ->assertSessionHasErrors(['signIn' => 'Your Sign-in Provider didn’t share everything the Hub needs. Please allow access to your name, email, VATSIM details and continued access when you sign in.']);

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }

    #[TestWith([ControllerRating::Suspended])]
    #[TestWith([ControllerRating::Inactive])]
    public function test_suspended_and_inactive_vatsim_members_are_turned_away(ControllerRating $rating): void
    {
        $this->signInThroughProvider(self::connectMember(1234567, $rating))
            ->assertRedirect('/sign-in')
            ->assertSessionHasErrors(['signIn' => 'Your VATSIM account is suspended or inactive, so you can’t sign in.']);

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }
}
