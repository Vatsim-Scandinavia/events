<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Enums\SignInProvider;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Fir;
use App\Models\IntegrationSetting;
use App\Models\Role;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\VaccIdentity;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'vacc' => fn () => app(VaccIdentity::class)->effective(),
            // The sign-in page offers dev sign-in links only when this is `local`.
            'environment' => app()->environment(),
            'auth' => [
                'user' => fn () => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'cid' => $request->user()->id,
                    'rating' => $request->user()->rating?->label(),
                    'subdivision' => $request->user()->subdivision,
                    'isAdministrator' => $request->user()->can('administer'),
                    /*
                     * Which permissions the user holds, keyed by permission name, and which admin
                     * pages they may open and whether they may create events, keyed by policy ability.
                     */
                    'can' => collect(Permission::cases())
                        ->mapWithKeys(fn (Permission $permission) => [$permission->value => $request->user()->can($permission->value)])
                        ->put('createEvent', $request->user()->can('create', Event::class))
                        ->put('viewAnyUser', $request->user()->can('viewAny', User::class))
                        ->put('viewAnyRole', $request->user()->can('viewAny', Role::class))
                        ->put('viewAnyFir', $request->user()->can('viewAny', Fir::class))
                        ->put('viewAnyEventType', $request->user()->can('viewAny', EventType::class))
                        ->put('viewAnyIntegration', $request->user()->can('viewAny', IntegrationSetting::class))
                        ->put('updateSiteSettings', $request->user()->can('update', SiteSetting::class)),
                ] : null,
                'signIn' => [
                    // The sign-in page, which sign-in links go to.
                    'page' => route('login', absolute: false),
                    // Names the provider when there's only one to choose.
                    'label' => count($providers = SignInProvider::setUp()) === 1
                        ? $providers[0]->signInLabel()
                        : __('Sign in'),
                ],
            ],
            // The IANA time zone event times are shown in; UTC (zulu) unless the user picked another.
            'displayTimezone' => fn () => $request->user()?->displayTimezone() ?? 'UTC',
        ];
    }
}
