<?php

namespace App\Http\Middleware;

use App\Domain\Admin\SettingsRepository;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Maintenance mode makes ordinary users read-only (HLD B5.7, G-20, G-35). `maintenance-readonly`
 * refuses the route to everyone except the superadmin, who keeps their own features;
 * `maintenance-readonly:purchases` refuses it to the superadmin as well, because nobody buys
 * credits during maintenance. A JSON request gets 423 `{code, message}`, a page request goes back
 * with the maintenance message as a toast. Stripe's webhook and the account-security routes
 * don't use it, so payments and sign-in keep working.
 */
class MaintenanceReadOnly
{
    public function __construct(private SettingsRepository $settings) {}

    public function handle(Request $request, Closure $next, string ...$options): Response
    {
        $maintenance = $this->settings->group('maintenance');

        if (! filter_var($maintenance['enabled'], FILTER_VALIDATE_BOOL)) {
            return $next($request);
        }

        $isPurchase = in_array('purchases', $options, true);

        if (! $isPurchase && $request->user()?->isSuperAdmin()) {
            return $next($request);
        }

        $message = (string) $maintenance['message'];

        if ($request->expectsJson()) {
            return response()->json(['code' => 'maintenance', 'message' => $message], 423);
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return back();
    }
}
