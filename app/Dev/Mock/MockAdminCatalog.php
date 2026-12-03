<?php

namespace App\Dev\Mock;

use Illuminate\Http\Request;

/**
 * Admin Templates, Tones and Credit Packages (A10). `?state=empty` previews
 * empty lists. Preview-only.
 */
final class MockAdminCatalog
{
    private const array LIMITS = ['descriptionMax' => 200, 'promptMax' => 20000];

    /**
     * @return array<string, mixed>
     */
    public static function templatesProps(Request $request): array
    {
        $empty = $request->query('state') === 'empty';

        return [
            'tab' => $request->query('tab') === 'categories' ? 'categories' : 'templates',
            'templates' => $empty ? [] : self::templates(),
            'categories' => $empty ? [] : [
                ...MockCatalog::categories(),
                // An empty category, so delete can be previewed.
                ['id' => 8, 'name' => 'Events', 'slug' => 'events', 'is_active' => false, 'sort_order' => 8, 'templates_count' => 0],
            ],
            'limits' => self::LIMITS,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function tonesProps(Request $request): array
    {
        return [
            'tones' => $request->query('state') === 'empty' ? [] : MockCatalog::adminSystemTones(),
            'limits' => ['styleMax' => 5000],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function packagesProps(Request $request): array
    {
        return [
            'packages' => $request->query('state') === 'empty' ? [] : array_values(array_filter(
                MockBilling::adminPackages(),
                fn (array $package): bool => $package['deleted_at'] === null,
            )),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function templates(): array
    {
        return array_map(fn (array $template): array => [
            ...$template,
            'updated_by' => $template['id'] % 2 === 0 ? 'Kyaw Min' : 'Su Su Hlaing',
            'used_30d' => $template['is_active'] ? 2200 - $template['sort_order'] * 97 : 0,
        ], MockCatalog::adminTemplates());
    }
}
