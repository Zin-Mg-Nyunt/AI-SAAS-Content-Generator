<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Landing page preview (A1). Preview routes are never registered while testing
 * (D-012), so routes/dev.php is loaded explicitly.
 */
beforeEach(function () {
    // Preview pages are left out of production builds (D-015), so these tests
    // check props without loading assets from the Vite manifest.
    $this->withoutVite();

    Route::middleware('web')->group(base_path('routes/dev.php'));
    Route::getRoutes()->refreshNameLookups();
});

it('renders the landing page with the active catalog and packages', function () {
    $this->get('/dev/ui/landing?as=guest')
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/Landing')
            ->where('settings.site_name', 'Wordcraft')
            ->where('settings.maintenance.enabled', false)
            ->has('categories', 6)
            ->has('templates', 18)
            ->where('templates.0.name', 'Facebook Post')
            ->has('packages', 3)
            ->where('templatesError', false)
            ->where('packagesError', false));
});

it('never sends template system prompts to the landing page', function () {
    $response = $this->get('/dev/ui/landing?as=guest');

    $response->assertInertia(fn (Assert $page) => $page
        ->has('templates.0', fn (Assert $template) => $template
            ->hasAll(['id', 'slug', 'name', 'description', 'icon', 'category_id', 'category_name'])
            ->missing('system_prompt')));

    expect($response->getContent())->not->toContain('system_prompt');
});

it('renders the empty state without templates or packages', function () {
    $this->get('/dev/ui/landing?state=empty')
        ->assertInertia(fn (Assert $page) => $page
            ->where('categories', [])
            ->where('templates', [])
            ->where('packages', [])
            ->where('templatesError', false));
});

it('renders the load-error state for templates and packages', function () {
    $this->get('/dev/ui/landing?state=error')
        ->assertInertia(fn (Assert $page) => $page
            ->where('templates', [])
            ->where('templatesError', true)
            ->where('packagesError', true));
});

it('falls back to the default state for an unknown state', function () {
    $this->get('/dev/ui/landing?state=bogus')
        ->assertInertia(fn (Assert $page) => $page->has('templates', 18));
});

it('shows maintenance in the settings when the preview toggle is on', function () {
    $this->get('/dev/ui/landing?maintenance=1')
        ->assertInertia(fn (Assert $page) => $page
            ->where('settings.maintenance.enabled', true)
            ->where('preview.maintenance', true));
});

it('maps the landing preview to the real root path', function () {
    $this->get('/dev/ui/landing')
        ->assertInertia(fn (Assert $page) => $page->where('preview.routes./', '/dev/ui/landing'));
});

it('prints the landing SEO tags server-side for crawlers', function () {
    // Inertia v3 renders the page through Vite's dev SSR while the dev server
    // runs (public/hot exists), which replaces the Blade <x-inertia::head>
    // fallback. Production has no SSR (HLD C1), so check the fallback only.
    config(['inertia.ssr.enabled' => false]);

    $response = $this->get('/dev/ui/landing?as=guest');

    $response->assertOk()
        ->assertSee('<title>Wordcraft</title>', false)
        ->assertSee('<meta name="description" content="Placeholder: template-based AI writing', false)
        ->assertSee('<meta property="og:title" content="Wordcraft" data-inertia="og:title">', false)
        ->assertSee('<meta property="og:type" content="website" data-inertia="og:type">', false)
        ->assertSee('property="og:url" content="'.url('/dev/ui/landing').'"', false)
        ->assertSee('<meta name="twitter:card" content="summary" data-inertia="twitter:card">', false)
        ->assertDontSee('og:image', false);
});

it('keeps the default title and no landing tags on other pages', function () {
    $this->get('/dev/ui')
        ->assertOk()
        ->assertDontSee('og:title', false)
        ->assertDontSee('data-inertia="description"', false);
});
