<?php

use App\Domain\Billing\Models\CreditPackage;
use App\Domain\Catalog\LandingCatalog;
use App\Domain\Catalog\Models\Template;
use App\Domain\Catalog\Models\TemplateCategory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

it('lists only active templates in active categories, ordered, without the system prompt', function () {
    $blog = TemplateCategory::factory()->create(['name' => 'Blog', 'slug' => 'blog', 'sort_order' => 2]);
    $ads = TemplateCategory::factory()->create(['name' => 'Ads', 'slug' => 'ads', 'sort_order' => 1]);
    $hidden = TemplateCategory::factory()->create(['is_active' => false]);
    TemplateCategory::factory()->create(['name' => 'Empty', 'slug' => 'empty']);

    Template::factory()->create(['category_id' => $blog->id, 'name' => 'B Post', 'slug' => 'b-post', 'sort_order' => 1]);
    Template::factory()->create(['category_id' => $ads->id, 'name' => 'A Ad', 'slug' => 'a-ad', 'sort_order' => 1]);
    Template::factory()->create(['category_id' => $ads->id, 'name' => 'A Early', 'slug' => 'a-early', 'sort_order' => 0]);
    Template::factory()->inactive()->create(['category_id' => $ads->id]);
    Template::factory()->create(['category_id' => $hidden->id]);

    $catalog = app(LandingCatalog::class)->catalog();

    expect(array_column($catalog['categories'], 'slug'))->toBe(['ads', 'blog'])
        ->and(array_column($catalog['templates'], 'slug'))->toBe(['a-early', 'a-ad', 'b-post'])
        ->and($catalog['templates'][0])->not->toHaveKey('system_prompt')
        ->and($catalog['templates'][0]['category_name'])->toBe('Ads');
});

it('lists only active packages in sort order and not deleted ones', function () {
    CreditPackage::factory()->create(['name' => 'Second', 'sort_order' => 2]);
    CreditPackage::factory()->create(['name' => 'First', 'sort_order' => 1, 'is_highlighted' => true]);
    CreditPackage::factory()->inactive()->create();
    CreditPackage::factory()->create()->delete();

    $packages = app(LandingCatalog::class)->packages();

    expect(array_column($packages, 'name'))->toBe(['First', 'Second'])
        ->and($packages[0])->toBe(['id' => $packages[0]['id'], 'name' => 'First', 'credits' => 50, 'price_cents' => 499, 'currency' => 'usd', 'is_highlighted' => true]);
});

it('serves from the cache until a template, category or package changes', function () {
    $template = Template::factory()->create(['name' => 'Old name']);
    $package = CreditPackage::factory()->create(['name' => 'Old pack']);
    $landing = app(LandingCatalog::class);
    $landing->catalog();
    $landing->packages();

    expect(Cache::has(LandingCatalog::CATALOG_KEY))->toBeTrue()
        ->and(Cache::has(LandingCatalog::PACKAGES_KEY))->toBeTrue();

    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });
    $landing->catalog();
    $landing->packages();
    expect($queries)->toBe(0);

    $template->update(['name' => 'New name']);
    expect($landing->catalog()['templates'][0]['name'])->toBe('New name');

    $package->update(['name' => 'New pack']);
    expect($landing->packages()[0]['name'])->toBe('New pack');
});

it('clears the cache when a category is deactivated or a package is deleted', function () {
    $template = Template::factory()->create();
    $package = CreditPackage::factory()->create();
    $landing = app(LandingCatalog::class);
    expect($landing->catalog()['templates'])->toHaveCount(1)
        ->and($landing->packages())->toHaveCount(1);

    $template->category->update(['is_active' => false]);
    $package->delete();

    expect($landing->catalog()['templates'])->toBe([])
        ->and($landing->packages())->toBe([]);
});

it('keeps the old cache when the change is rolled back', function () {
    $template = Template::factory()->create(['name' => 'Kept']);
    $landing = app(LandingCatalog::class);
    $landing->catalog();

    try {
        DB::transaction(function () use ($template) {
            $template->update(['name' => 'Rolled back']);

            throw new RuntimeException('fail');
        });
    } catch (RuntimeException) {
    }

    expect(Cache::has(LandingCatalog::CATALOG_KEY))->toBeTrue()
        ->and($landing->catalog()['templates'][0]['name'])->toBe('Kept');
});
