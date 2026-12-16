<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only a superadmin can use 2FA, and it is optional for them (D-040). They manage it from
 * Settings → Two-Factor (`/settings/two-factor/*`, TwoFactorController), which enforces the HLD
 * rules: a current code before regenerating codes or moving to a new device, the typed password
 * to turn it off, recovery codes shown once, and a new secret that only replaces the old one once
 * confirmed. Fortify's own setup, management and disable routes skip those rules, so they answer
 * 403 for everyone. The challenge routes stay open: they only work for an account that already
 * has a confirmed secret.
 */
class RestrictTwoFactorRoutes
{
    private const array OPEN = ['two-factor.login', 'two-factor.login.store'];

    public function handle(Request $request, Closure $next): Response
    {
        $name = (string) $request->route()?->getName();

        abort_if(str_starts_with($name, 'two-factor.') && ! in_array($name, self::OPEN, true), 403);

        return $next($request);
    }
}
