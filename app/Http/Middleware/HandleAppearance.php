<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class HandleAppearance
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // A signed-in user's saved theme wins, so a new browser starts with the right theme.
        $user = $request->user();

        View::share('appearance', $user instanceof User ? $user->theme : ($request->cookie('appearance') ?? 'system'));

        return $next($request);
    }
}
