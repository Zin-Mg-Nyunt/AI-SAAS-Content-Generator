<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Password confirmation for users who have a password. A Google-only user has nothing to
 * confirm, and must still reach the Password tab to set a first password (D-044, R3).
 */
class RequirePasswordIfSet
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->password === null) {
            return $next($request);
        }

        return app(RequirePassword::class)->handle($request, $next);
    }
}
