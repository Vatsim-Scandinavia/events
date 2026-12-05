<?php

namespace App\Providers;

use App\Auth\Authorization;
use App\Auth\Where;
use App\Enums\Permission;
use App\Integrations\Integrations;
use App\Models\Fir;
use App\Models\User;
use App\Services\DisplayTime;
use App\Socialite\HandoverProvider;
use App\Socialite\VatsimConnectProvider;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\ViteException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use Laravel\Socialite\Contracts\Factory as SocialiteFactory;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\SocialiteManager;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Resolved fresh each time, so it always follows whoever is signed in.
        $this->app->bind(DisplayTime::class, fn () => DisplayTime::for(auth()->user()));

        // Socialite keeps each driver for the life of the process, along with its request and the
        // member it last signed in, so each new request (in tests, or under Octane) starts afresh.
        $this->app->rebinding('request', function (Application $app) {
            if ($app->resolved(SocialiteFactory::class) && ($socialite = $app->make(SocialiteFactory::class)) instanceof SocialiteManager) {
                $socialite->forgetDrivers();
            }
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Administrators may do everything. Every permission is a gate of the same name, granted
        // through the user's roles: given a FIR, roles held Hub-wide or in it count; without one,
        // holding it anywhere is enough.
        $authorization = $this->app->make(Authorization::class);

        Gate::before(fn (User $user) => $authorization->isAdministrator($user) ? true : null);

        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user, ?Fir $fir = null) => $authorization->holds($user, $permission, $fir !== null ? Where::in($fir) : Where::anywhere()));
        }

        // Roles and the hub's settings, FIRs and event types are shared by every FIR, so only
        // Administrators may change them.
        Gate::define('administer', fn (User $user) => $authorization->isAdministrator($user));

        // Generous for people clicking around, but stops scripts hammering bookings and admin pages.
        RateLimiter::for('signed-in', fn (Request $request) => Limit::perMinute(120)->by((string) $request->user()?->id));
        RateLimiter::for('sign-in', fn (Request $request) => Limit::perMinute(10)->by((string) $request->ip()));
        // The public API has no sign-in, so it's limited per address.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by((string) $request->ip()));

        // One Socialite driver per Sign-in Provider, configured in config/services.php.
        Socialite::extend('vatsim', fn () => Socialite::buildProvider(VatsimConnectProvider::class, config('services.vatsim')));
        Socialite::extend('handover', fn () => Socialite::buildProvider(HandoverProvider::class, config('services.handover')));

        app(Integrations::class)->boot();

        Inertia::handleExceptionsUsing(function (ExceptionResponse $response) {
            $status = $response->statusCode();
            $request = $response->request;

            // The branded page needs the frontend build too, so when that's what failed, fall back
            // to the plain page in resources/views/errors.
            if ($this->isFrontendFailure($response->exception)) {
                return null;
            }

            // Keep Laravel's detailed error page for server errors while debugging, and plain JSON for API clients.
            $debugging = $status >= 500 && config('app.debug');
            $wantsJson = $request->expectsJson() && ! $request->inertia();

            if (in_array($status, [403, 404, 419, 429, 500, 503], true) && ! $debugging && ! $wantsJson) {
                return $response->render('Error', ['status' => $status, 'message' => $this->refusalReason($response->exception)])->withSharedData();
            }

            return null;
        });
    }

    /**
     * Why a policy refused, when it said so: the message it denied with. Other errors, and
     * refusals without a reason, give none, so nothing internal reaches the page.
     */
    private function refusalReason(Throwable $exception): ?string
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof AuthorizationException) {
                return $current->response()?->message();
            }
        }

        return null;
    }

    /**
     * Whether the exception, or one it wraps, is the frontend build missing or broken.
     */
    private function isFrontendFailure(Throwable $exception): bool
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof ViteException) {
                return true;
            }
        }

        return false;
    }
}
