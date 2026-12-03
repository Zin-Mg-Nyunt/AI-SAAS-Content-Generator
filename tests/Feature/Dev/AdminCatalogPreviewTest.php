<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Admin Templates, Tones and Credit Packages previews (A10). Preview routes are
 * never registered while testing (D-012), so routes/dev.php is loaded explicitly.
 */
beforeEach(function () {
    $this->withoutVite();

    Route::middleware('web')->group(base_path('routes/dev.php'));
    Route::getRoutes()->refreshNameLookups();
});

it('lists templates and categories for the admin', function () {
    $this->get('/dev/ui/admin/templates?tab=categories')
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Templates')
            ->where('auth.user.role', 'admin')
            ->where('tab', 'categories')
            ->has('templates', 20)
            ->has('categories', 8));
});

it('sends what the template panel needs, to admins', function () {
    $this->get('/dev/ui/admin/templates')
        ->assertInertia(fn (Assert $page) => $page
            ->where('limits.promptMax', 20000)
            ->has('templates.0.system_prompt'));
});

it('lists system tones and the packages that are not deleted', function () {
    $this->get('/dev/ui/admin/tones')
        ->assertInertia(fn (Assert $page) => $page->component('admin/Tones')->has('tones', 6));

    $this->get('/dev/ui/admin/packages')
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Packages')
            ->where('packages', fn ($packages) => collect($packages)->every(fn ($package) => $package['deleted_at'] === null)));
});

it('keeps system prompts out of the user-facing generate page', function () {
    $props = $this->get('/dev/ui/generate')->viewData('page')['props'];

    expect(json_encode($props))->not->toContain('system_prompt')->not->toContain('style_instructions');
});
