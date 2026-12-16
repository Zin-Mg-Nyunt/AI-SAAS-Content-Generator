<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Admin\PublicSiteSettings;
use App\Domain\Identity\AuthNotice;
use App\Domain\Identity\PendingGoogleLink;
use App\Domain\Identity\TwoFactorEnrolment;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Settings\SettingsPageController;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The single public authentication page `/auth` (HLD A5, A3 P2–P2e, D-019). The mode comes from
 * `?mode=`; the forms post to Fortify's routes, which stay unchanged. Fortify's own GET pages
 * (/login, /register, …) redirect here. A signed-in superadmin opens 2FA setup from Settings.
 */
class AuthPageController extends Controller
{
    /** Modes a guest can open. */
    private const array GUEST_MODES = ['login', 'register', 'forgot', 'reset', 'google-link', 'two-factor'];

    public function __invoke(Request $request, PublicSiteSettings $publicSettings): Response|RedirectResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        $mode = (string) $request->query('mode', 'login');
        $session = $request->session();

        if ($user !== null) {
            if ($mode === 'two-factor-setup' && $user->isSuperAdmin()) {
                return $this->renderTwoFactorSetup($request, $publicSettings, $user);
            }

            return $mode === 'verification-expired'
                ? $this->render($request, $publicSettings, 'verification-expired', email: $user->email)
                : redirect($user->isSuperAdmin() ? '/admin' : config()->string('fortify.home'));
        }

        if (! in_array($mode, [...self::GUEST_MODES, 'verification-expired'], true)
            || ($mode === 'two-factor' && ! $session->has('login.id'))
            || ($mode === 'google-link' && PendingGoogleLink::email($session) === null)) {
            $mode = 'login';
        }

        // Leaving the 2FA step for another mode drops the half-finished login.
        if ($mode !== 'two-factor') {
            $session->forget(['login.id', 'login.remember']);
        }

        $intended = $this->safeIntended($request->query('intended'));

        if ($intended !== null) {
            $session->put('url.intended', $intended);
        }

        return match ($mode) {
            'reset' => $this->renderReset($request, $publicSettings, $intended),
            'google-link' => $this->render($request, $publicSettings, $mode, email: PendingGoogleLink::email($session), intended: $intended),
            default => $this->render($request, $publicSettings, $mode, intended: $intended),
        };
    }

    private function renderReset(Request $request, PublicSiteSettings $publicSettings, ?string $intended): Response
    {
        $token = (string) $request->query('token', '');
        $email = (string) $request->query('email', '');
        $user = $email === '' ? null : User::query()->where('email', $email)->first();
        $isValid = $user !== null && $token !== '' && Password::broker()->tokenExists($user, $token);

        return $this->render($request, $publicSettings, 'reset',
            email: $email === '' ? null : $email,
            resetToken: $isValid ? $token : null,
            resetLinkExpired: ! $isValid,
            intended: $intended,
        );
    }

    /**
     * 2FA setup (HLD A3 P2c), opened from Settings → Two-Factor → Turn on: the QR code and key of
     * the secret waiting in the session. Without a fresh enrolment the admin goes back to Settings.
     */
    private function renderTwoFactorSetup(Request $request, PublicSiteSettings $publicSettings, User $user): Response|RedirectResponse
    {
        $secret = TwoFactorEnrolment::secret($request->session(), $user, TwoFactorEnrolment::TURN_ON);

        if ($secret === null || $user->two_factor_confirmed_at !== null) {
            return redirect(SettingsPageController::url('two-factor'));
        }

        return $this->render($request, $publicSettings, 'two-factor-setup', twoFactor: [
            'qrSvg' => TwoFactorEnrolment::qrCodeSvg($user, $secret),
            'secret' => TwoFactorEnrolment::displaySecret($secret),
        ]);
    }

    /**
     * @param  array{qrSvg: string, secret: string}|null  $twoFactor
     */
    private function render(
        Request $request,
        PublicSiteSettings $publicSettings,
        string $mode,
        ?string $email = null,
        ?string $resetToken = null,
        bool $resetLinkExpired = false,
        ?string $intended = null,
        ?array $twoFactor = null,
    ): Response {
        $settings = $publicSettings->toArray();

        return Inertia::render('public/Auth', [
            'mode' => $mode,
            'settings' => [
                'site_name' => $settings['site_name'],
                'registration_enabled' => $settings['registration_enabled'],
                'maintenance' => $settings['maintenance'],
                'signup_bonus' => $settings['signup_bonus'],
                'support_email' => $settings['support_email'],
            ],
            'email' => $email,
            'resetToken' => $resetToken,
            'resetLinkExpired' => $resetLinkExpired,
            'intended' => $intended,
            'notice' => AuthNotice::current($request->session()),
            'twoFactor' => $twoFactor,
        ]);
    }

    /**
     * Only a path on this site ("/generate?template=x"), never another host, so the page after
     * login can't be used to send people elsewhere.
     */
    private function safeIntended(mixed $value): ?string
    {
        if (! is_string($value) || $value === '' || strlen($value) > 2000) {
            return null;
        }

        $isLocalPath = str_starts_with($value, '/')
            && ! str_starts_with($value, '//')
            && ! str_contains($value, '\\')
            && ! preg_match('/[\x00-\x1F\x7F]/', $value);

        return $isLocalPath ? $value : null;
    }
}
