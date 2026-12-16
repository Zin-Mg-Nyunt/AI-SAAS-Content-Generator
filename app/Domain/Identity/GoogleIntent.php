<?php

namespace App\Domain\Identity;

use App\Models\User;
use Illuminate\Contracts\Session\Session;

/**
 * Why a signed-in user was sent to Google (D-041), and the proof a Google re-authentication left:
 * - `connect`: link a Google account to the signed-in account;
 * - `reauth`: prove again that the user controls the linked Google account (prompt=login), as a
 *   Google-only user must before unlinking or changing the email;
 * - `delete`: the same proof, after which the callback deletes the account at once (HLD B1.4).
 * Both the round trip and the proof are valid for MAX_AGE_MINUTES (HLD B1.4: 5 minutes). The
 * intent also remembers which Settings tab the user came from, so the callback returns there.
 *
 * @phpstan-type Intent array{purpose: string, user_id: int, started_at: int, tab?: string}
 * @phpstan-type Reauth array{user_id: int, provider_user_id: string, confirmed_at: int}
 */
class GoogleIntent
{
    public const string CONNECT = 'connect';

    public const string REAUTH = 'reauth';

    public const string DELETE = 'delete';

    public const int MAX_AGE_MINUTES = 5;

    private const string INTENT_KEY = 'google_intent';

    private const string REAUTH_KEY = 'google_reauth';

    public static function start(Session $session, User $user, string $purpose, string $tab = 'profile'): void
    {
        $session->put(self::INTENT_KEY, [
            'purpose' => $purpose,
            'user_id' => $user->getKey(),
            'started_at' => now()->getTimestamp(),
            'tab' => $tab,
        ]);
    }

    /**
     * Returns the purpose and return tab of a fresh round trip started by this user, and clears it.
     *
     * @return array{purpose: string, tab: string}|null
     */
    public static function pull(Session $session, User $user): ?array
    {
        /** @var Intent|null $intent */
        $intent = $session->pull(self::INTENT_KEY);

        if (! is_array($intent) || $intent['user_id'] !== $user->getKey() || self::isStale($intent['started_at'])) {
            return null;
        }

        return ['purpose' => $intent['purpose'], 'tab' => $intent['tab'] ?? 'profile'];
    }

    public static function confirmReauth(Session $session, User $user, string $providerUserId): void
    {
        $session->put(self::REAUTH_KEY, [
            'user_id' => $user->getKey(),
            'provider_user_id' => $providerUserId,
            'confirmed_at' => now()->getTimestamp(),
        ]);
    }

    public static function hasFreshReauth(Session $session, User $user, string $providerUserId): bool
    {
        /** @var Reauth|null $reauth */
        $reauth = $session->get(self::REAUTH_KEY);

        return is_array($reauth)
            && $reauth['user_id'] === $user->getKey()
            && $reauth['provider_user_id'] === $providerUserId
            && ! self::isStale($reauth['confirmed_at']);
    }

    public static function forgetReauth(Session $session): void
    {
        $session->forget(self::REAUTH_KEY);
    }

    private static function isStale(int $timestamp): bool
    {
        return $timestamp < now()->subMinutes(self::MAX_AGE_MINUTES)->getTimestamp();
    }
}
