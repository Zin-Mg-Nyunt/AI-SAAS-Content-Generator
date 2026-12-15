<?php

namespace App\Http\Controllers;

use App\Domain\Admin\PublicSiteSettings;
use App\Domain\Catalog\LandingCatalog;
use Closure;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * The landing page (HLD A4) for guests and signed-in visitors. Templates and packages come from
 * the cached LandingCatalog; if loading one of them fails, only that section shows a retry
 * (A4.4) and the rest of the page still renders. System prompts are never read (G-9).
 */
class LandingController extends Controller
{
    /** @var array<string, array<mixed>|null> Loaded per request, so props that share data read it once. */
    private array $loaded = [];

    public function __invoke(PublicSiteSettings $settings, LandingCatalog $catalog): Response
    {
        $this->loaded = [];
        $loadCatalog = fn (): ?array => $this->load('catalog', fn (): array => $catalog->catalog());
        $loadPackages = fn (): ?array => $this->load('packages', fn (): array => $catalog->packages());

        return Inertia::render('public/Landing', [
            'settings' => fn (): array => $settings->toArray(),
            'categories' => fn (): array => $loadCatalog()['categories'] ?? [],
            'templates' => fn (): array => $loadCatalog()['templates'] ?? [],
            'packages' => fn (): array => $loadPackages() ?? [],
            'templatesError' => fn (): bool => $loadCatalog() === null,
            'packagesError' => fn (): bool => $loadPackages() === null,
        ]);
    }

    /**
     * The loaded value, or null after reporting the failure. Each key is loaded once per request.
     *
     * @param  Closure(): array<mixed>  $loader
     * @return array<mixed>|null
     */
    private function load(string $key, Closure $loader): ?array
    {
        if (! array_key_exists($key, $this->loaded)) {
            try {
                $this->loaded[$key] = $loader();
            } catch (Throwable $exception) {
                report($exception);

                $this->loaded[$key] = null;
            }
        }

        return $this->loaded[$key];
    }
}
