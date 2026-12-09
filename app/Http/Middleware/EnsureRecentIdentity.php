<?php

namespace App\Http\Middleware;

use App\Domain\Identity\GoogleIntent;
use App\Models\User;
use Closure;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Proof that the person at the keyboard owns the account before a sensitive change (D-044):
 * a recent password confirmation for password users, a fresh Google sign-in (D-041) for a
 * Google-only user.
 */
class EnsureRecentIdentity
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->password !== null) {
            return app(RequirePassword::class)->handle($request, $next);
        }

        $account = $user->socialAccounts()->where('provider', 'google')->first();

        if ($account !== null && GoogleIntent::hasFreshReauth($request->session(), $user, $account->provider_user_id)) {
            return $next($request);
        }

        return redirect('/settings?tab=email')->withErrors([
            'reauthenticate' => 'Sign in with Google again to continue.',
        ]);
    }
}
