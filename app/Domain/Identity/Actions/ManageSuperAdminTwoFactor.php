<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Admin\AdminAudit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\RecoveryCode;

/**
 * Settings → Two-Factor for the superadmin (HLD A5, U6, D-040). Every change locks the user row
 * and re-checks the 2FA state under the lock, so two tabs can't interleave (for example turn 2FA
 * off in one tab while the other confirms a new device). Each change is in the Admin Activity
 * Log without secrets (HLD A7). Codes and secrets are never logged.
 */
class ManageSuperAdminTwoFactor
{
    public const int RECOVERY_CODE_COUNT = 8;

    public function __construct(private TwoFactorAuthenticationProvider $provider, private AdminAudit $audit) {}

    /** Whether the code is valid now for the account's current secret. */
    public function isCurrentCode(User $user, string $code): bool
    {
        return $user->two_factor_confirmed_at !== null
            && $user->two_factor_secret !== null
            && $this->provider->verify(decrypt($user->two_factor_secret), $code);
    }

    /** Whether the code is valid now for a secret that is still waiting in the session. */
    public function isCodeFor(string $secret, string $code): bool
    {
        return $this->provider->verify($secret, $code);
    }

    /**
     * Turns 2FA on with a secret the admin has just proved, and returns the new recovery codes.
     *
     * @return list<string>
     *
     * @throws ValidationException when 2FA is already on
     */
    public function turnOn(User $user, string $secret): array
    {
        $codes = $this->newRecoveryCodes();

        DB::transaction(function () use ($user, $secret, $codes): void {
            $locked = $this->lock($user);

            if ($locked->two_factor_confirmed_at !== null) {
                throw ValidationException::withMessages(['code' => 'Two-factor authentication is already on.']);
            }

            $locked->forceFill([
                'two_factor_secret' => encrypt($secret),
                'two_factor_recovery_codes' => encrypt(json_encode($codes)),
                'two_factor_confirmed_at' => now(),
            ])->save();

            $this->audit->record($locked, 'admin.two_factor_enabled', 'user', $locked->id);
        });

        $user->refresh();

        // Opens the 2FA gate for this session, so turning 2FA on never signs the admin out.
        TwoFactorAuthenticationConfirmed::dispatch($user);

        return $codes;
    }

    /**
     * Moves 2FA to a new device. The recovery codes stay as they are.
     *
     * @throws ValidationException when 2FA was turned off meanwhile
     */
    public function changeDevice(User $user, string $secret): void
    {
        DB::transaction(function () use ($user, $secret): void {
            $locked = $this->lock($user);

            if ($locked->two_factor_confirmed_at === null) {
                throw ValidationException::withMessages(['code' => 'Two-factor authentication is off. Turn it on instead.']);
            }

            $locked->forceFill([
                'two_factor_secret' => encrypt($secret),
                'two_factor_confirmed_at' => now(),
            ])->save();

            $this->audit->record($locked, 'admin.two_factor_device_changed', 'user', $locked->id);
        });

        $user->refresh();
    }

    /**
     * Replaces every recovery code and returns the new ones (shown once).
     *
     * @return list<string>
     *
     * @throws ValidationException when 2FA is off
     */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = $this->newRecoveryCodes();

        DB::transaction(function () use ($user, $codes): void {
            $locked = $this->lock($user);

            if ($locked->two_factor_confirmed_at === null) {
                throw ValidationException::withMessages(['code' => 'Two-factor authentication is off.']);
            }

            $locked->forceFill(['two_factor_recovery_codes' => encrypt(json_encode($codes))])->save();

            $this->audit->record($locked, 'admin.two_factor_recovery_codes_regenerated', 'user', $locked->id);
        });

        $user->refresh();
        RecoveryCodesGenerated::dispatch($user);

        return $codes;
    }

    public function turnOff(User $user): void
    {
        $changed = DB::transaction(function () use ($user): bool {
            $locked = $this->lock($user);

            if ($locked->two_factor_secret === null && $locked->two_factor_confirmed_at === null) {
                return false;
            }

            $locked->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ])->save();

            $this->audit->record($locked, 'admin.two_factor_disabled', 'user', $locked->id);

            return true;
        });

        $user->refresh();

        if ($changed) {
            TwoFactorAuthenticationDisabled::dispatch($user);
        }
    }

    private function lock(User $user): User
    {
        return User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * @return list<string>
     */
    private function newRecoveryCodes(): array
    {
        return array_map(fn (): string => RecoveryCode::generate(), range(1, self::RECOVERY_CODE_COUNT));
    }
}
