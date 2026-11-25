<?php

namespace App\Dev;

use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollectionInterface;

/**
 * Builds the map of real application paths to their preview paths from the routes
 * registered in routes/dev.php (D-012). Screen routes are named `dev.ui.screen.*`
 * and mirror the real path under /dev/ui; preview tools (`dev.ui.tools.*`) and the
 * index are excluded. Preview-only.
 */
final class PreviewRoutes
{
    public const string PREFIX = 'dev/ui';

    public const string SCREEN_NAME_PREFIX = 'dev.ui.screen.';

    /** Preview paths that do not simply mirror the real path. */
    private const array REAL_PATH_OVERRIDES = [
        'landing' => '/',
    ];

    /**
     * @return array<string, string> real path => preview path, e.g. "/generate" => "/dev/ui/generate"
     */
    public static function map(RouteCollectionInterface $routes): array
    {
        $map = [];

        foreach ($routes->getRoutes() as $route) {
            if (! self::isScreen($route)) {
                continue;
            }

            $relative = substr($route->uri(), strlen(self::PREFIX) + 1);

            $map[self::REAL_PATH_OVERRIDES[$relative] ?? '/'.$relative] = '/'.$route->uri();
        }

        ksort($map);

        return $map;
    }

    private static function isScreen(Route $route): bool
    {
        return str_starts_with((string) $route->getName(), self::SCREEN_NAME_PREFIX)
            && str_starts_with($route->uri(), self::PREFIX.'/');
    }
}
