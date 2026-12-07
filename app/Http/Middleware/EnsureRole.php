<?php

namespace App\Http\Middleware;

use App\Domain\Identity\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `role:superadmin` guards the admin area on the server (HLD C7.1). The frontend only hides links. */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $required = UserRole::tryFrom($role);

        abort_unless($required !== null && $request->user()?->role === $required, 403);

        return $next($request);
    }
}
