<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Exceptions\AdminRoleException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Lost device and lost recovery codes: removes the 2FA secret so the superadmin enrols again
 * at the next login (HLD A5). Every session ends. The reset is only logged for now; the Admin
 * Activity Log arrives in phases 10-11.
 */
class ResetSuperAdminTwoFactor
{
    public function __construct(private RevokeUserSessions $revokeSessions) {}

    /**
     * @throws AdminRoleException
     */
    public function handle(User $user): void
    {
        if (! $user->isSuperAdmin()) {
            throw AdminRoleException::notAnAdmin();
        }

        DB::transaction(fn () => $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save());

        $this->revokeSessions->handle($user);

        Log::warning('Superadmin two-factor authentication was reset.', ['user_id' => $user->id]);
    }
}
