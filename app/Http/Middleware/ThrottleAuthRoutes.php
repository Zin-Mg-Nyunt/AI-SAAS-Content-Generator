<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds the HLD C7.4 limits to the Fortify routes, which has no setting for them:
 * register 3/hour per IP, forgot password 3/hour per email, verification resend
 * 1/minute and 6/hour. The limiters are defined in FortifyServiceProvider.
 */
class ThrottleAuthRoutes
{
    private const array LIMITERS = [
        'register.store' => 'register',
        'password.email' => 'forgot-password',
        'verification.send' => 'verification-resend',
    ];

    public function __construct(private ThrottleRequests $throttle) {}

    public function handle(Request $request, Closure $next): Response
    {
        $limiter = self::LIMITERS[$request->route()?->getName()] ?? null;

        return $limiter === null
            ? $next($request)
            : $this->throttle->handle($request, $next, $limiter);
    }
}
