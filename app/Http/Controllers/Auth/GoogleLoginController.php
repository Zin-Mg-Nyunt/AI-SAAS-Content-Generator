<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\Actions\CreateGoogleUser;
use App\Domain\Identity\Actions\LinkGoogleAccount;
use App\Domain\Identity\AuthNotice;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\GoogleIntent;
use App\Domain\Identity\LoginMethod;
use App\Domain\Identity\Models\SocialAccount;
use App\Domain\Identity\PendingGoogleLink;
use App\Domain\Identity\RegistrationGate;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Settings\GoogleAccountController;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Google sign-in (HLD B1.2):
 * - a linked Google account signs its user in (suspension refused, as for passwords);
 * - an unknown Google account whose email has no user creates a Google-only account, unless
 *   registration is closed (G-20);
 * - an unknown Google account whose email belongs to a user is never linked automatically:
 *   it waits in the session until the owner logs in with the password (PendingGoogleLink).
 * A superadmin with 2FA on goes to Fortify's challenge instead of being logged in (D-040).
 * The callback also ends the Settings round trips of a signed-in user (connect, re-authenticate; D-041).
 */
class GoogleLoginController extends Controller
{
    public const string FAILED_MESSAGE = 'Google sign-in failed, try again.';

    public function redirect(): SymfonyRedirectResponse
    {
        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request, RegistrationGate $registration, CreateGoogleUser $createUser, LinkGoogleAccount $link): Response
    {
        $signedIn = $request->user();

        if ($signedIn instanceof User) {
            return $this->signedInCallback($request, $signedIn, $link);
        }

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable) {
            return $this->failed();
        }

        $providerUserId = (string) $google->getId();
        $email = Str::lower(trim((string) $google->getEmail()));

        if ($providerUserId === '' || $email === '') {
            return $this->failed();
        }

        $linked = SocialAccount::query()
            ->with('user')
            ->where('provider', 'google')
            ->where('provider_user_id', $providerUserId)
            ->first();

        if ($linked?->user !== null) {
            return $this->signIn($request, $linked->user);
        }

        $existing = User::query()->where('email', $email)->first();

        if ($existing !== null) {
            if ($existing->status !== UserStatus::Active) {
                return $this->failed();
            }

            PendingGoogleLink::start($request->session(), $existing, $providerUserId, $email);

            return redirect('/auth?mode=google-link');
        }

        if (! $registration->isOpen()) {
            return redirect('/auth?mode=login')->withErrors(['email' => 'Registration is closed.']);
        }

        $raw = $google instanceof GoogleUser ? $google->getRaw() : [];

        try {
            $user = $createUser->handle(
                $providerUserId,
                $email,
                $google->getName(),
                filter_var($raw['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN),
            );
        } catch (UniqueConstraintViolationException) {
            return $this->failed();
        }

        return $this->signIn($request, $user);
    }

    private function signIn(Request $request, User $user): Response
    {
        if ($user->status !== UserStatus::Active) {
            return $this->failed();
        }

        if ($user->isSuspended()) {
            AuthNotice::flashSuspended($request->session(), $user);

            return redirect('/auth?mode=login')->withErrors(['email' => $user->suspensionMessage()]);
        }

        if ($user->isSuperAdmin() && $user->two_factor_confirmed_at !== null) {
            $request->session()->put([
                'login.id' => $user->getKey(),
                'login.remember' => false,
                LoginMethod::SESSION_KEY => LoginMethod::GOOGLE,
            ]);

            return redirect('/auth?mode=two-factor');
        }

        $request->session()->forget(LoginMethod::SESSION_KEY);
        LoginMethod::markRequestAsGoogle($request);

        Auth::guard(config('fortify.guard'))->login($user);
        $request->session()->regenerate();

        return app(LoginResponse::class)->toResponse($request);
    }

    /**
     * The end of a round trip a signed-in user started from Settings (D-041): connect a Google
     * account, or confirm a fresh sign-in to the linked one. Without a fresh intent the user is
     * simply sent home, as the guest-only routes do.
     */
    private function signedInCallback(Request $request, User $user, LinkGoogleAccount $link): Response
    {
        $purpose = GoogleIntent::pull($request->session(), $user);

        if ($purpose === null) {
            return redirect(config()->string('fortify.home'));
        }

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable) {
            return $this->settingsError(self::FAILED_MESSAGE);
        }

        $providerUserId = (string) $google->getId();

        if ($providerUserId === '') {
            return $this->settingsError(self::FAILED_MESSAGE);
        }

        if ($purpose === GoogleIntent::REAUTH) {
            $linkedId = $user->socialAccounts()->where('provider', 'google')->value('provider_user_id');

            if ($linkedId !== $providerUserId) {
                return $this->settingsError('That is not the Google account linked to this account.');
            }

            GoogleIntent::confirmReauth($request->session(), $user, $providerUserId);

            return redirect(GoogleAccountController::SETTINGS_URL)->with('status', 'google-reauthenticated');
        }

        if (SocialAccount::query()->where('provider_user_id', $providerUserId)->exists()) {
            return $this->settingsError('This Google account is already linked to an account.');
        }

        if (! $link->handle($user, $providerUserId, Str::lower(trim((string) $google->getEmail())))) {
            return $this->settingsError('Unlink the current Google account first.');
        }

        return redirect(GoogleAccountController::SETTINGS_URL)->with('status', 'google-linked');
    }

    private function settingsError(string $message): RedirectResponse
    {
        return redirect(GoogleAccountController::SETTINGS_URL)->withErrors(['google' => $message]);
    }

    private function failed(): RedirectResponse
    {
        return redirect('/auth?mode=login')->withErrors(['email' => self::FAILED_MESSAGE]);
    }
}
