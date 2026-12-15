<?php

namespace App\Domain\Identity;

use App\Models\User;
use Illuminate\Contracts\Session\Session;

/**
 * A message above the login form that is not a field error (HLD A5, B1.1): today only a
 * suspension, shown with the support email. Flashed for the next /auth page.
 */
class AuthNotice
{
    public const string SESSION_KEY = 'auth_notice';

    public static function flashSuspended(Session $session, User $user): void
    {
        $session->flash(self::SESSION_KEY, [
            'kind' => 'suspended',
            'title' => rtrim($user->suspensionMessage(), '.'),
        ]);
    }

    /**
     * @return array{kind: string, title: string}|null
     */
    public static function current(Session $session): ?array
    {
        $notice = $session->get(self::SESSION_KEY);

        return is_array($notice) && isset($notice['kind'], $notice['title'])
            ? ['kind' => (string) $notice['kind'], 'title' => (string) $notice['title']]
            : null;
    }
}
