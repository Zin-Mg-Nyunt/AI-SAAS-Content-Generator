<?php

use App\Domain\Admin\Models\AdminActivityLog;
use App\Domain\Billing\Models\CreditPackage;
use App\Domain\Billing\Models\Payment;
use App\Domain\Catalog\LandingCatalog;
use App\Domain\Catalog\Models\SystemTone;
use App\Domain\Catalog\Models\Template;
use App\Domain\Catalog\Models\TemplateCategory;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create(['name' => 'Kyaw Min']);
    $this->category = TemplateCategory::factory()->create(['name' => 'Blog']);
});

/**
 * @return array<string, mixed>
 */
function templateFields(array $overrides = []): array
{
    return [
        'name' => 'Blog Outline',
        'category_id' => test()->category->id,
        'description' => 'A section-by-section outline.',
        'icon' => 'ListTree',
        'system_prompt' => 'Write an outline.',
        'is_active' => true,
        'sort_order' => '3',
        ...$overrides,
    ];
}

test('only the superadmin manages the catalog', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('admin.templates.index'))->assertForbidden();
    $this->actingAs($user)->postJson(route('admin.templates.store'), templateFields())->assertForbidden();
    $this->actingAs($user)->deleteJson(route('admin.catalog.destroy', ['kind' => 'categories', 'id' => $this->category->id]))->assertForbidden();
});

test('creating a template stores it, audits the prompt and clears the landing cache', function () {
    Cache::put(LandingCatalog::CATALOG_KEY, ['stale'], 60);

    $response = $this->actingAs($this->admin)->postJson(route('admin.templates.store'), templateFields())->assertOk();

    $template = Template::query()->findOrFail($response->json('id'));
    expect($template)
        ->slug->toBe('blog-outline')
        ->sort_order->toBe(3)
        ->and(Cache::has(LandingCatalog::CATALOG_KEY))->toBeFalse();
    expect(AdminActivityLog::query()->sole())
        ->action->toBe('template.created')
        ->target_id->toBe($template->id)
        ->after->toMatchArray(['name' => 'Blog Outline', 'system_prompt' => 'Write an outline.']);
});

test('editing a template records the prompt before and after', function () {
    $template = Template::factory()->for($this->category, 'category')->create(['system_prompt' => 'Old prompt.']);

    $this->actingAs($this->admin)
        ->putJson(route('admin.templates.update', $template), templateFields(['name' => $template->name, 'system_prompt' => 'New prompt.']))
        ->assertOk();

    expect(AdminActivityLog::query()->sole())
        ->action->toBe('template.updated')
        ->before->toMatchArray(['system_prompt' => 'Old prompt.'])
        ->after->toMatchArray(['system_prompt' => 'New prompt.']);
});

test('template names are unique within their category only', function () {
    Template::factory()->for($this->category, 'category')->create(['name' => 'Blog Outline', 'slug' => 'blog-outline']);
    $other = TemplateCategory::factory()->create();

    $this->actingAs($this->admin)->postJson(route('admin.templates.store'), templateFields())
        ->assertJsonValidationErrors(['name' => 'already exists in this category']);
    $this->actingAs($this->admin)->postJson(route('admin.templates.store'), templateFields(['category_id' => $other->id]))
        ->assertOk()
        ->assertJsonPath('message', 'Template created');

    expect(Template::query()->where('name', 'Blog Outline')->pluck('slug')->sort()->values()->all())->toBe(['blog-outline', 'blog-outline-2']);
});

test('the server re-checks template fields', function () {
    $this->actingAs($this->admin)
        ->postJson(route('admin.templates.store'), templateFields([
            'category_id' => 999, 'icon' => 'Skull', 'system_prompt' => str_repeat('a', 20001), 'description' => '', 'sort_order' => '-1',
        ]))
        ->assertJsonValidationErrors(['category_id', 'icon', 'system_prompt', 'description', 'sort_order']);

    expect(Template::query()->count())->toBe(0);
});

test('a category with templates cannot be deleted', function () {
    Template::factory()->for($this->category, 'category')->create();

    $this->actingAs($this->admin)
        ->deleteJson(route('admin.catalog.destroy', ['kind' => 'categories', 'id' => $this->category->id]))
        ->assertConflict()
        ->assertJsonPath('message', 'This category still has 1 template. Move or delete them first.');

    expect($this->category->fresh())->not->toBeNull();
});

test('deleting a template keeps the generations that used it', function () {
    $template = Template::factory()->for($this->category, 'category')->create();
    $generation = Generation::factory()->ended(GenerationStatus::Completed)->create(['template_id' => $template->id]);

    $this->actingAs($this->admin)
        ->deleteJson(route('admin.catalog.destroy', ['kind' => 'templates', 'id' => $template->id]))
        ->assertOk();

    expect(Template::query()->find($template->id))->toBeNull()
        ->and($generation->fresh())->template_id->toBeNull()
        ->snapshot->toHaveKey('template')
        ->and(AdminActivityLog::query()->sole()->action)->toBe('template.deleted');
});

test('deactivating is audited and leaves a queued generation alone', function () {
    $template = Template::factory()->for($this->category, 'category')->create();
    $generation = Generation::factory()->create(['template_id' => $template->id]);

    $this->actingAs($this->admin)
        ->patchJson(route('admin.catalog.active', ['kind' => 'templates', 'id' => $template->id]), ['active' => false])
        ->assertOk();

    expect($template->fresh()->is_active)->toBeFalse()
        ->and($generation->fresh()->status)->toBe(GenerationStatus::Queued)
        ->and(AdminActivityLog::query()->sole())
        ->action->toBe('template.deactivated');
});

test('reorder saves the whole order in one request', function () {
    $tones = SystemTone::factory()->count(3)->sequence(['sort_order' => 1], ['sort_order' => 2], ['sort_order' => 3])->create();
    $order = [$tones[2]->id, $tones[0]->id, $tones[1]->id];

    $this->actingAs($this->admin)
        ->postJson(route('admin.catalog.reorder', ['kind' => 'tones']), ['ids' => $order])
        ->assertOk();

    expect(SystemTone::query()->orderBy('sort_order')->pluck('id')->all())->toBe($order)
        ->and(AdminActivityLog::query()->sole()->action)->toBe('tone.reordered');

    $this->actingAs($this->admin)
        ->postJson(route('admin.catalog.reorder', ['kind' => 'tones']), ['ids' => [$tones[0]->id, $tones[1]->id]])
        ->assertConflict();
});

test('an unknown kind is not found', function () {
    $this->actingAs($this->admin)->postJson('/admin/users/reorder', ['ids' => [1]])->assertNotFound();
    $this->actingAs($this->admin)->deleteJson('/admin/settings/1')->assertNotFound();
});

test('system tones need a name and style instructions', function () {
    $this->actingAs($this->admin)
        ->postJson(route('admin.tones.store'), ['name' => '', 'style_instructions' => '', 'is_active' => true, 'sort_order' => 1])
        ->assertJsonValidationErrors(['name', 'style_instructions']);

    $this->actingAs($this->admin)
        ->postJson(route('admin.tones.store'), ['name' => 'Playful', 'description' => '', 'style_instructions' => 'Be light.', 'sample_content' => '', 'is_active' => true, 'sort_order' => 4])
        ->assertOk();

    expect(SystemTone::query()->where('name', 'Playful')->sole())
        ->description->toBeNull()
        ->sample_content->toBeNull();
});

test('only one package is highlighted', function () {
    $highlighted = CreditPackage::factory()->create(['is_highlighted' => true]);
    $package = CreditPackage::factory()->create();

    $this->actingAs($this->admin)
        ->putJson(route('admin.packages.update', $package), [
            'name' => 'Standard', 'credits' => 150, 'price_cents' => 999, 'is_highlighted' => true, 'is_active' => true, 'sort_order' => 2,
        ])
        ->assertOk();

    expect($package->fresh())->is_highlighted->toBeTrue()->price_cents->toBe(999)
        ->and($highlighted->fresh()->is_highlighted)->toBeFalse();
});

test('a deleted package is kept for its payments and leaves the list', function () {
    $package = CreditPackage::factory()->create();
    Payment::factory()->create(['package_id' => $package->id]);

    $this->actingAs($this->admin)
        ->deleteJson(route('admin.catalog.destroy', ['kind' => 'packages', 'id' => $package->id]))
        ->assertOk();

    expect(CreditPackage::withTrashed()->find($package->id)->trashed())->toBeTrue();
    $this->actingAs($this->admin)->get(route('admin.packages.index'))
        ->assertInertia(fn (Assert $page) => $page->component('admin/Packages')->has('packages', 0));
});

test('the templates page lists usage and the last editor', function () {
    $template = Template::factory()->for($this->category, 'category')->create();
    Generation::factory()->ended()->create(['template_id' => $template->id]);
    $this->actingAs($this->admin)->patchJson(route('admin.catalog.active', ['kind' => 'templates', 'id' => $template->id]), ['active' => true]);

    $this->actingAs($this->admin)
        ->get(route('admin.templates.index', ['tab' => 'categories']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Templates')
            ->where('tab', 'categories')
            ->where('templates.0.id', $template->id)
            ->where('templates.0.used_30d', 1)
            ->where('templates.0.updated_by', 'Kyaw Min')
            ->where('templates.0.category_name', 'Blog')
            ->where('categories.0.templates_count', 1)
            ->where('limits', ['descriptionMax' => 200, 'promptMax' => 20000]));
});
