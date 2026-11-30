<?php

namespace App\Http\Controllers\Auth;

use App\Auth\ReturnPath;
use App\Enums\SignInProvider;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The sign-in page, and signing out.
 *
 * With APP_ENV=local the page also offers a one-click sign-in as each of the VATSIM Connect sandbox's
 * test members, the CIDs the seeder uses. APP_ENV=local is the only guard, as in Control Center:
 * outside it the CIDs aren't sent and the dev route is a 404, whatever the request says. A server
 * must never run with APP_ENV=local.
 */
class SessionsController extends Controller
{
    /** The sandbox's test members, CIDs 10000001 to 10000010. */
    private const array DevCids = [10000001, 10000002, 10000003, 10000004, 10000005, 10000006, 10000007, 10000008, 10000009, 10000010];

    /**
     * A sign-in link passes the page it was on as `return`, which the buttons carry on, so people
     * land back there afterwards.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('Auth/SignIn', [
            'providers' => array_map(fn (SignInProvider $provider) => [
                'label' => $provider->signInLabel(),
                'url' => route('auth.redirect', $provider, absolute: false),
            ], SignInProvider::setUp()),
            'returnTo' => ReturnPath::from($request->query('return')),
            'devCids' => app()->environment('local') ? self::DevCids : null,
        ]);
    }

    /**
     * Sign in as a sandbox test member, creating their Account the first time.
     */
    public function store(Request $request, int $cid): RedirectResponse
    {
        abort_unless(app()->environment('local') && in_array($cid, self::DevCids, true), 404);

        ReturnPath::remember($request->input('return'));

        Auth::login(User::query()->firstOrCreate(['id' => $cid], ['name' => "VATSIM {$cid}"]));
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()->intended('/');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
