<?php

namespace App\Domain\Catalog;

use App\Domain\Billing\Models\CreditPackage;
use App\Domain\Catalog\Models\Template;
use App\Domain\Catalog\Models\TemplateCategory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What the landing page shows (HLD A4 sections 5 and 6): active categories, templates and credit
 * packages, cached under `landing:catalog` and `landing:packages`. Observers clear both when an
 * admin changes a template, category or package. The system prompt is never read here.
 */
class LandingCatalog
{
    public const string CATALOG_KEY = 'landing:catalog';

    public const string PACKAGES_KEY = 'landing:packages';

    /**
     * Active categories that have at least one active template, and those templates, both in the
     * admin's sort order and then by name.
     *
     * @return array{categories: list<array{id: int, name: string, slug: string}>, templates: list<array{id: int, slug: string, name: string, description: string, icon: string, category_id: int, category_name: string}>}
     */
    public function catalog(): array
    {
        return Cache::rememberForever(self::CATALOG_KEY, function (): array {
            $templates = Template::query()
                ->select(['id', 'slug', 'name', 'description', 'icon', 'category_id'])
                ->where('is_active', true)
                ->whereHas('category', fn ($query) => $query->where('is_active', true))
                ->with('category:id,name,slug,sort_order')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();

            $categories = TemplateCategory::query()
                ->select(['id', 'name', 'slug'])
                ->where('is_active', true)
                ->whereIn('id', $templates->pluck('category_id')->unique())
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();

            return [
                'categories' => array_values($categories->map(fn (TemplateCategory $category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'slug' => $category->slug,
                ])->all()),
                'templates' => array_values($templates->map(fn (Template $template): array => [
                    'id' => $template->id,
                    'slug' => $template->slug,
                    'name' => $template->name,
                    'description' => $template->description,
                    'icon' => $template->icon,
                    'category_id' => $template->category_id,
                    'category_name' => $template->category->name,
                ])->all()),
            ];
        });
    }

    /**
     * @return list<array{id: int, name: string, credits: int, price_cents: int, currency: string, is_highlighted: bool}>
     */
    public function packages(): array
    {
        return Cache::rememberForever(self::PACKAGES_KEY, fn (): array => array_values(CreditPackage::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (CreditPackage $package): array => [
                'id' => $package->id,
                'name' => $package->name,
                'credits' => $package->credits,
                'price_cents' => $package->price_cents,
                'currency' => $package->currency,
                'is_highlighted' => $package->is_highlighted,
            ])->all()));
    }

    /** Clears both keys once the surrounding transaction (if any) has committed. */
    public function forget(): void
    {
        DB::afterCommit(function (): void {
            Cache::forget(self::CATALOG_KEY);
            Cache::forget(self::PACKAGES_KEY);
        });
    }
}
