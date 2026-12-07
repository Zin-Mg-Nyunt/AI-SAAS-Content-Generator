<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only a superadmin can use 2FA, and it is optional for them (D-040): Fortify's setup,
 * management and disable routes answer 403 for everyone else. The challenge routes stay open
 * because they only work for an account that already has a confirmed secret.
 */
class RestrictTwoFactorRoutes
{
    private const array OPEN = ['two-factor.login', 'two-factor.login.store'];

    public function handle(Request $request, Closure $next): Response
    {
        $name = (string) $request->route()?->getName();

        if (! str_starts_with($name, 'two-factor.') || in_array($name, self::OPEN, true)) {
            return $next($request);
        }

        abort_unless($request->user()?->isSuperAdmin(), 403);

        return $next($request);
    }
}
