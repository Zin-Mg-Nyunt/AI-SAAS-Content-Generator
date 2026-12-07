<?php

namespace App\Domain\Identity;

use App\Models\User;
use Illuminate\Contracts\Session\Session;

/**
 * Remembers in the session that a superadmin has passed the second factor (D-040).
 * The flag holds the user id and dies with the session, so every new session starts at the
 * login and 2FA steps.
 */
class TwoFactorGate
{
    public const string SESSION_KEY = 'two_factor_passed_user_id';

    public static function markPassed(Session $session, User $user): void
    {
        $session->put(self::SESSION_KEY, $user->getKey());
    }

    public static function hasPassed(Session $session, User $user): bool
    {
        return $session->get(self::SESSION_KEY) === $user->getKey();
    }
}
