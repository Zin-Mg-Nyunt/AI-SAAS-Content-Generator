<?php

namespace App\Http\Controllers\Settings;

use App\Concerns\PasswordValidationRules;
use App\Domain\Identity\Actions\UnlinkGoogleAccount;
use App\Domain\Identity\GoogleIntent;
use App\Domain\Identity\Models\SocialAccount;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

/**
 * Google link management for a signed-in user (D-041): one Google account at a time; connect
 * after password confirmation; unlink with the current password, or, for a Google-only user,
 * after a fresh Google sign-in and with a new password saved in the same transaction.
 * The Google round trips end in GoogleLoginController::callback.
 */
class GoogleAccountController extends Controller
{
    use PasswordValidationRules;

    public const string SETTINGS_URL = '/settings?tab=profile';

    public function connect(Request $request): SymfonyRedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($this->linkedAccount($user) !== null) {
            return redirect(self::SETTINGS_URL)->withErrors(['google' => 'Unlink the current Google account first.']);
        }

        GoogleIntent::start($request->session(), $user, GoogleIntent::CONNECT);

        return Socialite::driver('google')->redirect();
    }

    public function reauthenticate(Request $request): SymfonyRedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($this->linkedAccount($user) === null) {
            return redirect(self::SETTINGS_URL)->withErrors(['google' => 'Google is not linked to this account.']);
        }

        // Back to the tab that asked for it: Profile (unlink) or Email (email change, D-044).
        $tab = $request->query('tab') === 'email' ? 'email' : 'profile';

        GoogleIntent::start($request->session(), $user, GoogleIntent::REAUTH, $tab);

        /** @var GoogleProvider $google */
        $google = Socialite::driver('google');

        return $google->with(['prompt' => 'login'])->redirect();
    }

    public function destroy(Request $request, UnlinkGoogleAccount $unlink): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $account = $this->linkedAccount($user);

        if ($account === null) {
            return redirect(self::SETTINGS_URL)->withErrors(['google' => 'Google is not linked to this account.']);
        }

        if ($user->password !== null) {
            $request->validate(['current_password' => $this->currentPasswordRules()]);
            $unlink->handle($user, $account);
        } else {
            if (! GoogleIntent::hasFreshReauth($request->session(), $user, $account->provider_user_id)) {
                return redirect(self::SETTINGS_URL)->withErrors(['google' => 'Sign in with Google again before unlinking.']);
            }

            $validated = $request->validate(['password' => $this->passwordRules()]);
            $unlink->handle($user, $account, $validated['password']);
        }

        GoogleIntent::forgetReauth($request->session());

        return redirect(self::SETTINGS_URL)->with('status', 'google-unlinked');
    }

    private function linkedAccount(User $user): ?SocialAccount
    {
        return $user->socialAccounts()->where('provider', 'google')->first();
    }
}
