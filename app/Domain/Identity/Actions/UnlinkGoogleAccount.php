<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\SocialAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Unlinks the user's Google account (D-041). A Google-only user's new password is saved first,
 * in the same transaction, so the account always keeps a way to sign in: if anything fails,
 * the password is not saved and the Google link stays.
 */
class UnlinkGoogleAccount
{
    public function handle(User $user, SocialAccount $account, ?string $newPassword = null): void
    {
        DB::transaction(function () use ($user, $account, $newPassword): void {
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($newPassword !== null) {
                $locked->forceFill(['password' => $newPassword])->save();
            }

            if ($locked->password === null) {
                throw ValidationException::withMessages(['password' => 'Create a password before unlinking Google.']);
            }

            $deleted = SocialAccount::query()
                ->whereKey($account->getKey())
                ->where('user_id', $locked->getKey())
                ->delete();

            if ($deleted !== 1) {
                throw ValidationException::withMessages(['google' => 'Google is not linked to this account.']);
            }
        });

        $user->refresh();
    }
}
