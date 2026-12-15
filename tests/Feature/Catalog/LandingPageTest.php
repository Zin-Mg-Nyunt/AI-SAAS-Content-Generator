<?php

use App\Domain\Admin\SettingsRepository;
use App\Domain\Billing\Models\CreditPackage;
use App\Domain\Catalog\LandingCatalog;
use App\Domain\Catalog\Models\Template;
use App\Domain\Catalog\Models\TemplateCategory;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

it('renders the landing page on / with the active catalog and packages', function () {
    $category = TemplateCategory::factory()->create(['name' => 'Social', 'slug' => 'social']);
    Template::factory()->create(['category_id' => $category->id, 'name' => 'Facebook Post', 'slug' => 'facebook-post']);
    Template::factory()->inactive()->create(['category_id' => $category->id]);
    CreditPackage::factory()->create(['name' => 'Starter']);
    CreditPackage::factory()->inactive()->create();

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/Landing')
            ->where('categories.0.slug', 'social')
            ->has('templates', 1)
            ->where('templates.0.slug', 'facebook-post')
            ->has('packages', 1)
            ->where('packages.0.name', 'Starter')
            ->where('templatesError', false)
            ->where('packagesError', false)
            ->where('settings.registration_enabled', true)
            ->where('settings.maintenance.enabled', false));
});

it('never sends template system prompts to the landing page', function () {
    Template::factory()->create(['system_prompt' => 'SECRET-SYSTEM-PROMPT']);

    $response = $this->get('/');

    $response->assertInertia(fn (Assert $page) => $page
        ->has('templates.0', fn (Assert $template) => $template
            ->hasAll(['id', 'slug', 'name', 'description', 'icon', 'category_id', 'category_name'])
            ->missing('system_prompt')));

    expect($response->getContent())->not->toContain('SECRET-SYSTEM-PROMPT');
});

it('sends only the public settings, including maintenance and registration', function () {
    $settings = app(SettingsRepository::class);
    $settings->update('maintenance', ['enabled' => true, 'message' => 'Back soon.']);
    $settings->update('registration', ['enabled' => false]);
    $settings->update('credits', ['signup_bonus' => 7]);

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('settings.maintenance', ['enabled' => true, 'message' => 'Back soon.'])
        ->where('settings.registration_enabled', false)
        ->where('settings.signup_bonus', 7)
        ->missing('settings.generation_cost')
        ->missing('settings.from_address'));
});

it('is open to signed-in visitors too', function () {
    $this->actingAs(User::factory()->create())
        ->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('public/Landing'));
});

it('shows a retry for templates only when loading them fails', function () {
    CreditPackage::factory()->create(['name' => 'Starter']);
    $this->partialMock(LandingCatalog::class)
        ->shouldReceive('catalog')->andThrow(new RuntimeException('database down'));

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('templatesError', true)
            ->where('categories', [])
            ->where('templates', [])
            ->where('packagesError', false)
            ->has('packages', 1));
});

it('shows a retry for packages only when loading them fails', function () {
    Template::factory()->create();
    $this->partialMock(LandingCatalog::class)
        ->shouldReceive('packages')->andThrow(new RuntimeException('database down'));

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('packagesError', true)
            ->where('packages', [])
            ->where('templatesError', false)
            ->has('templates', 1));
});
