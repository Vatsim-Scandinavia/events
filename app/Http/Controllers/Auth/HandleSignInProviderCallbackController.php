<?php

namespace App\Http\Controllers\Auth;

use App\Auth\Controllers;
use App\Enums\SignInFailure;
use App\Enums\SignInProvider;
use App\Exceptions\SignInFailed;
use App\Http\Controllers\Controller;
use App\Models\User;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;

/**
 * Takes the Member back from the Sign-in Provider and signs them in as the CID it vouches for,
 * writing its Member Details onto their Account.
 */
class HandleSignInProviderCallbackController extends Controller
{
    /**
     * @throws SignInFailed which lands them back where they started, with the reason
     */
    public function __invoke(Request $request, SignInProvider $provider, Controllers $controllers): RedirectResponse
    {
        abort_unless($provider->isSetUp(), 404);

        $member = $this->member($request, $provider);

        if ($member->getId() === null || ! $member->isComplete) {
            throw new SignInFailed($provider, SignInFailure::DetailsNotShared);
        }

        if ($member->rating?->isSuspended()) {
            throw new SignInFailed($provider, SignInFailure::Suspended);
        }

        $user = User::query()->firstOrNew(['id' => $member->getId()])->applySignInDetails($member);
        $controllers->signedIn($user);

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()->intended('/');
    }

    /**
     * The member the provider vouches for. The state is used once, whatever happens, so a callback
     * can never be replayed.
     *
     * @throws SignInFailed
     */
    private function member(Request $request, SignInProvider $provider): SocialiteUser
    {
        if ($request->has('error')) {
            $request->session()->forget(['state', 'code_verifier']);

            throw new SignInFailed($provider, SignInFailure::Cancelled);
        }

        try {
            return Socialite::driver($provider->value)->user();
        } catch (InvalidStateException) {
            $request->session()->forget('code_verifier');

            throw new SignInFailed($provider, SignInFailure::Expired);
        } catch (TransferException $exception) {
            throw SignInFailed::providerUnavailable($provider, $exception);
        }
    }
}
