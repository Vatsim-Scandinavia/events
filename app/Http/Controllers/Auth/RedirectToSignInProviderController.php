<?php

namespace App\Http\Controllers\Auth;

use App\Auth\ReturnPath;
use App\Enums\SignInProvider;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Socialite\Socialite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends the Member to the Sign-in Provider. Socialite does the OAuth round trip, with state and
 * PKCE. Inertia visits bounced here by the auth middleware get a full page visit, since the
 * provider is another origin.
 */
class RedirectToSignInProviderController extends Controller
{
    public function __invoke(Request $request, SignInProvider $provider): Response
    {
        abort_unless($provider === SignInProvider::configured(), 404);

        ReturnPath::remember($request->query('return'));

        return Inertia::location(Socialite::driver($provider->value)->redirect()->getTargetUrl());
    }
}
