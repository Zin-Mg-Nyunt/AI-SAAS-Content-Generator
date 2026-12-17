<?php

use App\Http\Controllers\StripeWebhookController;
use App\Http\Middleware\EnsureNotSuspended;
use App\Http\Middleware\EnsureRecentIdentity;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureTwoFactorComplete;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\MaintenanceReadOnly;
use App\Http\Middleware\RequirePasswordIfSet;
use App\Http\Middleware\RestrictTwoFactorRoutes;
use App\Http\Middleware\ThrottleAuthRoutes;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Outside the `web` group: no session, no CSRF token; the signature is checked instead.
            Route::post('stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->alias([
            'role' => EnsureRole::class,
            'recent-identity' => EnsureRecentIdentity::class,
            'password-if-set' => RequirePasswordIfSet::class,
            'maintenance-readonly' => MaintenanceReadOnly::class,
        ]);

        $middleware->web(append: [
            ThrottleAuthRoutes::class,
            EnsureNotSuspended::class,
            RestrictTwoFactorRoutes::class,
            EnsureTwoFactorComplete::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // An expired or invalid verification link opens the "link expired" mode with a resend button (HLD B1.1, D-019).
        $exceptions->render(function (InvalidSignatureException $e, Request $request) {
            if ($request->route()?->getName() === 'verification.verify' && ! $request->expectsJson()) {
                return redirect('/auth?mode=verification-expired');
            }
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
