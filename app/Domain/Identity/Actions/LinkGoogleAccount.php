<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\SocialAccount;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Links a Google account to a user who has proven ownership (HLD B1.2). Refused when that
 * Google account is already linked to someone, or the user already has a Google account.
 */
class LinkGoogleAccount
{
    public function handle(User $user, string $providerUserId, string $email): bool
    {
        if (SocialAccount::query()->where('provider_user_id', $providerUserId)->exists()
            || $user->socialAccounts()->where('provider', 'google')->exists()) {
            return false;
        }

        try {
            $user->socialAccounts()->create([
                'provider' => 'google',
                'provider_user_id' => $providerUserId,
                'email' => $email,
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }
}
