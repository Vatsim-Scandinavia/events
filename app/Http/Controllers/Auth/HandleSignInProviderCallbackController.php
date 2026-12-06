<?php

namespace App\Http\Controllers\Auth;

use App\Auth\Controllers;
use App\Enums\SignInProvider;
use App\Http\Controllers\Controller;
use App\Models\User;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use RuntimeException;

/**
 * Takes the Member back from the Sign-in Provider and signs them in as the CID it vouches for,
 * writing its Member Details onto their Account.
 *
 * A failed sign-in goes back to the sign-in page with the reason, and its buttons are the retry. The
 * intended URL stays in the session, so a later successful sign-in still lands where they started.
 */
class HandleSignInProviderCallbackController extends Controller
{
    public function __invoke(Request $request, SignInProvider $provider, Controllers $controllers): RedirectResponse
    {
        abort_unless($provider->isSetUp(), 404);

        // They cancelled at the provider, or it sent back another error. The state is used once, but
        // only this attempt's: another tab's sign-in may have started since.
        if ($request->has('error')) {
            if ($request->filled('state') && $request->input('state') === $request->session()->get('state')) {
                $request->session()->forget(['state', 'code_verifier']);
            }

            return $this->failed('auth.failed');
        }

        try {
            $member = Socialite::driver($provider->value)->user();
        } catch (InvalidStateException) {
            $request->session()->forget('code_verifier');

            return $this->failed('auth.failed');
        } catch (TransferException $exception) {
            $this->reportProviderFailure($provider, $exception);

            return $this->failed('auth.failed');
        }

        if ($member->getId() === null) {
            return $this->failed('auth.details_not_shared');
        }

        if (! $member->isComplete) {
            return $this->failed('auth.details_not_shared');
        }

        if ($member->rating?->isSuspended()) {
            return $this->failed('auth.suspended');
        }

        $user = User::query()->firstOrNew(['id' => $member->getId()])->applySignInDetails($member);
        $controllers->signedIn($user);

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()->intended('/');
    }

    private function failed(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['signIn' => __($message)]);
    }

    /**
     * Reported with the status and OAuth error code alone, never a token or a code.
     */
    private function reportProviderFailure(SignInProvider $provider, TransferException $exception): void
    {
        $response = $exception instanceof RequestException ? $exception->getResponse() : null;
        $error = json_decode((string) $response?->getBody(), true)['error'] ?? null;
        $status = $response?->getStatusCode() ?? 'no response';
        // Only an OAuth error code shape is logged, so provider text can't carry secrets or forge log lines.
        $error = is_string($error) && preg_match('/^[a-z_]{1,50}$/', $error) ? $error : 'unrecognised';

        report(new RuntimeException("{$provider->label()} could not complete a sign-in (status: {$status}, error: {$error})."));
    }
}
