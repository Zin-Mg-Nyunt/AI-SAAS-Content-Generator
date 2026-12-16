<?php

namespace App\Http\Controllers\Settings;

use App\Concerns\PasswordValidationRules;
use App\Domain\Identity\Actions\ManageSuperAdminTwoFactor;
use App\Domain\Identity\TwoFactorEnrolment;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Settings → Two-Factor, superadmin only (HLD A5, U6, D-040). 2FA is optional:
 * - Turn on: after password confirmation, a new secret waits in the session and the admin goes to
 *   `/auth?mode=two-factor-setup`; confirming a code from the app turns 2FA on, keeps this session
 *   signed in and returns the 8 recovery codes once.
 * - Regenerate recovery codes and Set up a new device need a current code first. A new device
 *   gets a waiting secret too; the old device keeps working until the new one's code is confirmed.
 * - Turn off needs the account password typed again.
 * The answers are JSON with `Cache-Control: no-store`; codes and secrets are never logged.
 */
class TwoFactorController extends Controller
{
    use PasswordValidationRules;

    public function __construct(private ManageSuperAdminTwoFactor $twoFactor) {}

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);

        if ($user->two_factor_confirmed_at !== null) {
            return redirect(SettingsPageController::url('two-factor'))
                ->withErrors(['two_factor' => 'Two-factor authentication is already on.']);
        }

        TwoFactorEnrolment::start($request->session(), $user, TwoFactorEnrolment::TURN_ON);

        return redirect('/auth?mode=two-factor-setup');
    }

    public function confirm(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $code = $this->code($request);
        $secret = TwoFactorEnrolment::secret($request->session(), $user, TwoFactorEnrolment::TURN_ON);

        if ($secret === null) {
            throw ValidationException::withMessages(['code' => 'The setup has expired. Start again from Settings.']);
        }

        if (! $this->twoFactor->isCodeFor($secret, $code)) {
            throw ValidationException::withMessages(['code' => "That code isn't valid. Check the time on your device and try again."]);
        }

        $codes = $this->twoFactor->turnOn($user, $secret);
        TwoFactorEnrolment::forget($request->session());

        return $this->json(['message' => 'Two-factor authentication is on.', 'recoveryCodes' => $codes]);
    }

    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $this->ensureCurrentCode($user, $this->code($request));

        return $this->json([
            'message' => 'New recovery codes created. The old ones no longer work.',
            'recoveryCodes' => $this->twoFactor->regenerateRecoveryCodes($user),
        ]);
    }

    public function startNewDevice(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $this->ensureCurrentCode($user, $this->code($request));

        $secret = TwoFactorEnrolment::start($request->session(), $user, TwoFactorEnrolment::NEW_DEVICE);

        return $this->json([
            'message' => 'Scan the new QR code.',
            'setup' => [
                'qrSvg' => TwoFactorEnrolment::qrCodeSvg($user, $secret),
                'secret' => TwoFactorEnrolment::displaySecret($secret),
            ],
        ]);
    }

    public function confirmNewDevice(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $code = $this->code($request);
        $secret = TwoFactorEnrolment::secret($request->session(), $user, TwoFactorEnrolment::NEW_DEVICE);

        if ($secret === null) {
            throw ValidationException::withMessages(['code' => 'The new device setup has expired. Your current device still works. Start again.']);
        }

        if (! $this->twoFactor->isCodeFor($secret, $code)) {
            throw ValidationException::withMessages(['code' => "That code isn't valid. Use the code from the new device."]);
        }

        $this->twoFactor->changeDevice($user, $secret);
        TwoFactorEnrolment::forget($request->session());

        return $this->json(['message' => 'New device connected. The old one no longer works.']);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if ($user->password === null) {
            throw ValidationException::withMessages(['password' => 'Set a password first.']);
        }

        $request->validate(['password' => $this->currentPasswordRules()]);

        $this->twoFactor->turnOff($user);
        TwoFactorEnrolment::forget($request->session());

        return $this->json(['message' => 'Two-factor authentication is off.']);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    private function code(Request $request): string
    {
        return $request->validate(['code' => ['required', 'string', 'digits:6']])['code'];
    }

    private function ensureCurrentCode(User $user, string $code): void
    {
        if ($user->two_factor_confirmed_at === null) {
            throw ValidationException::withMessages(['code' => 'Two-factor authentication is off.']);
        }

        if (! $this->twoFactor->isCurrentCode($user, $code)) {
            throw ValidationException::withMessages(['code' => "That code isn't valid. Try the latest code from your app."]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function json(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'no-store, private');
    }
}
