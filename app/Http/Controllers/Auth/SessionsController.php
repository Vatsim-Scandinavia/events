<?php

namespace App\Http\Controllers\Auth;

use App\Enums\SignInProvider;
use App\Http\Controllers\Controller;
use App\Services\Auth\ReturnPath;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The sign-in page, and signing out.
 */
class SessionsController extends Controller
{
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
        ]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
