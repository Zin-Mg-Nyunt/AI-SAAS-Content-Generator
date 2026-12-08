<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Inertia\DevTools\DevTools;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Verifies a production deployment artifact and environment (D-015).
 *
 * Runs in the `production-artifact` CI job and, later, on the server before
 * `php artisan up`. Prints only setting names and pass/fail, never secret values.
 */
#[Signature('app:verify-production')]
#[Description('Verify the production environment and that no preview-only code or routes are present (D-015)')]
class VerifyProduction extends Command
{
    /** Class that exists only in the preview-only app/Dev folder. */
    private const string PREVIEW_PROBE_CLASS = 'App\\Dev\\Http\\PreviewPersona';

    private int $failures = 0;

    public function handle(): int
    {
        $this->components->info('Production verification (D-015)');

        $this->verifyEnvironment();
        $this->verifyPreviewPathsAbsent();
        $this->verifyNoPreviewRoutes();
        $this->verifyNoPreviewClasses();
        $this->verifyDevToolsDisabled();

        if ($this->failures > 0) {
            $this->components->error("{$this->failures} check(s) failed. Not ready for production.");

            return self::FAILURE;
        }

        $this->components->info('All production checks passed.');

        return self::SUCCESS;
    }

    private function verifyEnvironment(): void
    {
        $this->check('APP_ENV is production', $this->laravel->environment('production'));
        $this->check('APP_DEBUG is false', config('app.debug') === false);
        $this->check('PREVIEW_UI_ENABLED is false', config('app.preview_ui_enabled') === false);
        $this->check('APP_KEY is set', filled(config('app.key')));
        $this->check('EMAIL_HASH_KEY is set', filled(config('app.email_hash_key')));
    }

    private function verifyPreviewPathsAbsent(): void
    {
        $listFile = base_path('.preview-only-paths');
        $lines = is_file($listFile) ? file($listFile, FILE_IGNORE_NEW_LINES) : false;

        if ($lines === false) {
            $this->check('.preview-only-paths list is present and readable', false);

            return;
        }

        $present = collect($lines)
            ->map(fn (string $line) => trim($line))
            ->reject(fn (string $line) => $line === '' || str_starts_with($line, '#'))
            ->filter(fn (string $path) => file_exists(base_path($path)))
            ->values();

        $this->check(
            'no preview-only or test-only paths in the artifact',
            $present->isEmpty(),
            $present->isEmpty() ? null : 'present: '.$present->implode(', '),
        );
    }

    private function verifyNoPreviewRoutes(): void
    {
        $previewRoutes = collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route) => str_starts_with($route->uri(), 'dev/'))
            ->map(fn (Route $route) => $route->uri())
            ->values();

        $this->check(
            'no dev/* routes registered',
            $previewRoutes->isEmpty(),
            $previewRoutes->isEmpty() ? null : 'registered: '.$previewRoutes->implode(', '),
        );

        $this->check('/dev/ui does not match any route', ! $this->routeMatches('/dev/ui'));
    }

    private function verifyNoPreviewClasses(): void
    {
        $this->check('App\\Dev classes are not loadable', ! class_exists(self::PREVIEW_PROBE_CLASS));
    }

    private function verifyDevToolsDisabled(): void
    {
        $this->check('Inertia DevTools are disabled', ! DevTools::enabled());
    }

    private function routeMatches(string $uri): bool
    {
        try {
            RouteFacade::getRoutes()->match(Request::create($uri));

            return true;
        } catch (NotFoundHttpException) {
            return false;
        } catch (Throwable) {
            // e.g. MethodNotAllowed: a route exists for the path.
            return true;
        }
    }

    private function check(string $label, bool $passed, ?string $detail = null): void
    {
        $line = $detail === null ? $label : "{$label} ({$detail})";

        if ($passed) {
            $this->components->twoColumnDetail($line, '<fg=green;options=bold>PASS</>');

            return;
        }

        $this->failures++;
        $this->components->twoColumnDetail($line, '<fg=red;options=bold>FAIL</>');
    }
}
