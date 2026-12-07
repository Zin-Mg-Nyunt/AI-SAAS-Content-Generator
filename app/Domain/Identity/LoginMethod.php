<?php

namespace App\Domain\Identity;

use Illuminate\Http\Request;

/**
 * Tells the Login listeners whether a sign-in came from Google (HLD B1.2, C2 login_events).
 * A direct Google login marks the request; a Google login that must first pass the 2FA
 * challenge marks the session, because the Login event then fires on the challenge request.
 * A password login clears the session mark.
 */
class LoginMethod
{
    public const string SESSION_KEY = 'login.method';

    public const string GOOGLE = 'google';

    public static function markRequestAsGoogle(Request $request): void
    {
        $request->attributes->set('login_method', self::GOOGLE);
    }

    public static function isGoogle(Request $request): bool
    {
        return $request->attributes->get('login_method') === self::GOOGLE
            || ($request->hasSession() && $request->session()->get(self::SESSION_KEY) === self::GOOGLE);
    }
}
