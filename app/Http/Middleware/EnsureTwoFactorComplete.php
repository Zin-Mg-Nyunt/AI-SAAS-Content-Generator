<?php

namespace App\Http\Middleware;

use App\Domain\Identity\TwoFactorGate;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Two-factor authentication is optional for a superadmin (D-040). A superadmin who has turned it
 * on must pass the challenge in every session: one who is authenticated without having done so
 * (for example through a stale session) is logged out and must start again at the login.
 * A superadmin without 2FA, and every ordinary user, passes straight through.
 */
class EnsureTwoFactorComplete
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isSuperAdmin() || $user->two_factor_confirmed_at === null) {
            return $next($request);
        }

        if (TwoFactorGate::hasPassed($request->session(), $user)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Two-factor authentication is required.'], 403);
        }

        Auth::guard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
