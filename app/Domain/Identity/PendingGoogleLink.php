<?php

namespace App\Domain\Identity;

use App\Models\User;
use Illuminate\Contracts\Session\Session;

/**
 * A Google profile whose email belongs to an existing account (HLD B1.2, G-10). It is never
 * linked automatically: it waits in the session until the owner logs in with the account
 * password in the same browser session. It has no time limit (HLD gives none): it ends with
 * the session (logout or expiry) or when it is used.
 *
 * @phpstan-type Pending array{user_id: int, provider_user_id: string, email: string, password_proven: bool}
 */
class PendingGoogleLink
{
    public const string SESSION_KEY = 'google_link';

    public static function start(Session $session, User $user, string $providerUserId, string $email): void
    {
        $session->put(self::SESSION_KEY, [
            'user_id' => $user->getKey(),
            'provider_user_id' => $providerUserId,
            'email' => $email,
            'password_proven' => false,
        ]);
    }

    /** The email of the account waiting for the link, shown on the link form; null when none waits. */
    public static function email(Session $session): ?string
    {
        return self::current($session)['email'] ?? null;
    }

    /** Called after the account password was checked for this user. */
    public static function markPasswordProven(Session $session, User $user): void
    {
        $pending = self::current($session);

        if ($pending !== null && $pending['user_id'] === $user->getKey()) {
            $session->put(self::SESSION_KEY.'.password_proven', true);
        }
    }

    /**
     * Returns and removes the pending link once this user has proven the password.
     *
     * @return Pending|null
     */
    public static function takeProven(Session $session, User $user): ?array
    {
        $pending = self::current($session);

        if ($pending === null || ! $pending['password_proven'] || $pending['user_id'] !== $user->getKey()) {
            return null;
        }

        $session->forget(self::SESSION_KEY);

        return $pending;
    }

    /**
     * @return Pending|null
     */
    private static function current(Session $session): ?array
    {
        /** @var Pending|null $pending */
        $pending = $session->get(self::SESSION_KEY);

        return is_array($pending) ? $pending : null;
    }
}
