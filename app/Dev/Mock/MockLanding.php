<?php

namespace App\Dev\Mock;

/**
 * Props for the landing page preview (shape: LandingPageProps in
 * resources/js/types/pages/landing.ts). Preview-only.
 *
 * States: "default", "empty" (no active templates or packages) and "error"
 * (loading templates and packages failed; HLD A4.4).
 */
final class MockLanding
{
    public const array STATES = ['default', 'empty', 'error'];

    /**
     * @return array{settings: array<string, mixed>, categories: list<array{id: int, name: string, slug: string}>, templates: list<array<string, mixed>>, packages: list<array<string, mixed>>, templatesError: bool, packagesError: bool}
     */
    public static function page(string $state, bool $maintenance): array
    {
        $state = in_array($state, self::STATES, true) ? $state : 'default';
        $hasCatalog = $state === 'default';

        return [
            'settings' => MockSettings::public($maintenance),
            'categories' => $hasCatalog
                ? array_map(fn (array $category): array => [
                    'id' => $category['id'],
                    'name' => $category['name'],
                    'slug' => $category['slug'],
                ], MockCatalog::activeCategories())
                : [],
            'templates' => $hasCatalog ? MockCatalog::templates() : [],
            'packages' => $hasCatalog ? MockBilling::packages() : [],
            'templatesError' => $state === 'error',
            'packagesError' => $state === 'error',
        ];
    }
}
