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
