<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Billing\Models\Wallet;
use App\Domain\Identity\Actions\ManageSuperAdminTwoFactor;
use App\Domain\Identity\GoogleIntent;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Settings page (HLD A6 U6): one page, `/settings?tab=<name>`. Two-Factor is the superadmin's
 * only (D-040); Delete Account is never offered to a superadmin (D-039). An unknown or unavailable
 * tab opens Profile. Every rule is enforced again by the endpoints the tabs call.
 */
class SettingsPageController extends Controller
{
    /** @var list<string> */
    public const array TABS = ['profile', 'email', 'password', 'appearance', 'two-factor', 'delete-account'];

    /** Results of the Google round trips (D-041), shown as a toast on arrival. */
    private const array STATUS_TOASTS = [
        'google-linked' => 'Google account connected.',
        'google-unlinked' => 'Google account unlinked. Sign in with your email and password from now on.',
        'google-reauthenticated' => 'Google sign-in confirmed. You can continue.',
    ];

    public static function url(string $tab): string
    {
        return '/settings?tab='.$tab;
    }

    public static function tabFor(User $user, mixed $tab): string
    {
        $isAvailable = is_string($tab) && in_array($tab, self::TABS, true)
            && ! ($tab === 'two-factor' && ! $user->isSuperAdmin())
            && ! ($tab === 'delete-account' && $user->isSuperAdmin());

        return $isAvailable ? $tab : 'profile';
    }

    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $session = $request->session();
        $google = $user->socialAccounts()->where('provider', 'google')->first();
        $pending = $user->emailChangeRequest;

        $response = Inertia::render('user/Settings', [
            'tab' => self::tabFor($user, $request->query('tab')),
            'googleEmail' => $google?->email,
            'googleReauthenticated' => $google !== null && GoogleIntent::hasFreshReauth($session, $user, $google->provider_user_id),
            'pendingEmailChange' => $pending === null || $pending->isExpired()
                ? null
                : ['email' => $pending->new_email, 'expires_at' => $pending->expires_at->toIso8601String()],
            'theme' => $user->theme,
            'twoFactor' => $user->isSuperAdmin() ? $this->twoFactorStatus($user) : null,
            'account' => [
                'credits' => (int) Wallet::query()->find($user->id)?->available(),
                'isLastActiveAdmin' => false,
            ],
            // The tabs need to know the sign-in methods; only this page sends them.
            'auth' => ['user' => [
                ...$user->toArray(),
                'has_password' => $user->password !== null,
                'has_google' => $google !== null,
            ]],
        ]);

        $status = $session->get('status');
        $errors = $session->get('errors');
        $googleError = $errors instanceof ViewErrorBag ? $errors->first('google') : '';

        if (is_string($status) && isset(self::STATUS_TOASTS[$status])) {
            $response->flash('toast', ['type' => 'success', 'message' => self::STATUS_TOASTS[$status]]);
        } elseif ($googleError !== '' && ! $request->hasHeader('X-Inertia')) {
            // After a full page load from the Google callback; on a visit the tab shows the error itself.
            $response->flash('toast', ['type' => 'error', 'message' => $googleError]);
        }

        return $response;
    }

    /**
     * @return array{enabled: bool, recoveryCodesLeft: int, recoveryCodesTotal: int}
     */
    private function twoFactorStatus(User $user): array
    {
        $enabled = $user->two_factor_confirmed_at !== null && $user->two_factor_recovery_codes !== null;

        return [
            'enabled' => $user->two_factor_confirmed_at !== null,
            'recoveryCodesLeft' => $enabled ? count($user->recoveryCodes()) : 0,
            'recoveryCodesTotal' => ManageSuperAdminTwoFactor::RECOVERY_CODE_COUNT,
        ];
    }
}
