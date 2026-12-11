<?php

namespace App\Dev\Http;

use App\Dev\Mock\MockPersonas;
use App\Dev\Mock\MockSettings;
use App\Dev\PreviewRoutes;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shares a mock signed-in user, credits, maintenance, preview flags and the real-path => preview-path
 * route map (used by preview-mode navigation) with preview pages (D-012).
 *
 * `?as=guest|unverified|user|admin` and `?maintenance=1|0` switch the persona; the
 * choice is remembered in the session while browsing /dev/ui. Registered only on
 * the routes/dev.php group, never globally. Preview-only.
 */
final class PreviewPersona
{
    /** Request attribute preview routes read to build maintenance-aware mock props. */
    public const string ATTRIBUTE_MAINTENANCE = 'dev_preview.maintenance';

    /** Request attribute with the active persona, for routes with persona-aware props. */
    public const string ATTRIBUTE_PERSONA = 'dev_preview.persona';

    private const string SESSION_PERSONA = 'dev_preview.persona';

    private const string SESSION_MAINTENANCE = 'dev_preview.maintenance';

    public function handle(Request $request, Closure $next): Response
    {
        $persona = $this->resolvePersona($request);
        $maintenance = $this->resolveMaintenance($request);

        $request->attributes->set(self::ATTRIBUTE_MAINTENANCE, $maintenance);
        $request->attributes->set(self::ATTRIBUTE_PERSONA, $persona);

        Inertia::share([
            'auth' => ['user' => MockPersonas::user($persona)],
            'credits' => MockPersonas::credits($persona),
            // The real user's generations never reach the preview; its pages share mock ones.
            'generationTracking' => null,
            'stripeTestMode' => true,
            'maintenance' => MockSettings::public($maintenance)['maintenance'],
            'preview' => [
                'enabled' => true,
                'persona' => $persona,
                'maintenance' => $maintenance,
                'routes' => PreviewRoutes::map(Route::getRoutes()),
            ],
        ]);

        return $next($request);
    }

    private function resolvePersona(Request $request): string
    {
        $requested = $request->query('as');

        if (is_string($requested) && in_array($requested, MockPersonas::NAMES, true)) {
            $request->session()->put(self::SESSION_PERSONA, $requested);

            return $requested;
        }

        $stored = $request->session()->get(self::SESSION_PERSONA);

        return in_array($stored, MockPersonas::NAMES, true) ? $stored : MockPersonas::DEFAULT;
    }

    private function resolveMaintenance(Request $request): bool
    {
        if ($request->has('maintenance')) {
            $maintenance = $request->boolean('maintenance');
            $request->session()->put(self::SESSION_MAINTENANCE, $maintenance);

            return $maintenance;
        }

        return (bool) $request->session()->get(self::SESSION_MAINTENANCE, false);
    }
}
