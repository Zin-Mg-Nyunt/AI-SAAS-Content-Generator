<?php

namespace App\Domain\Identity\Listeners;

use App\Domain\Identity\LoginMethod;
use App\Domain\Identity\TwoFactorGate;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;

/**
 * Opens the 2FA gate for a superadmin after a valid code or recovery code at the challenge,
 * or after the setup code is confirmed (D-040: 2FA is optional). A superadmin who has just typed the password
 * counts as password-confirmed, which Fortify's enrolment routes require; a Google sign-in does not.
 */
class TrackSuperAdminTwoFactor
{
    public function subscribe(Dispatcher $events): void
    {
        $events->listen(ValidTwoFactorAuthenticationCodeProvided::class, [self::class, 'handleCodeAccepted']);
        $events->listen(TwoFactorAuthenticationConfirmed::class, [self::class, 'handleCodeAccepted']);
        $events->listen(Login::class, [self::class, 'handleLogin']);
    }

    public function handleCodeAccepted(ValidTwoFactorAuthenticationCodeProvided|TwoFactorAuthenticationConfirmed $event): void
    {
        if ($event->user->isSuperAdmin()) {
            TwoFactorGate::markPassed(session()->driver(), $event->user);
        }
    }

    public function handleLogin(Login $event): void
    {
        if ($event->user instanceof User && $event->user->isSuperAdmin() && ! LoginMethod::isGoogle(request())) {
            session()->put('auth.password_confirmed_at', time());
        }
    }
}
