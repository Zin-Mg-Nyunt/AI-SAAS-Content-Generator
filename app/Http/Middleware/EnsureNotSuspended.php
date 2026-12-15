<?php

namespace App\Http\Middleware;

use App\Domain\Identity\AuthNotice;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs on every authenticated request, so a suspension takes effect at once (HLD C7.1,
 * B5.4): the session ends and the user is sent to the login page with the message.
 */
class EnsureNotSuspended
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isSuspended()) {
            return $next($request);
        }

        $message = $user->suspensionMessage();

        Auth::guard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        AuthNotice::flashSuspended($request->session(), $user);

        return redirect('/auth?mode=login')->withErrors(['email' => $message]);
    }
}
