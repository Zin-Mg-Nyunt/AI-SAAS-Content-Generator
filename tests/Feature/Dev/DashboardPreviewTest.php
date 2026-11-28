<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * User dashboard preview (A3). Preview routes are never registered while testing
 * (D-012), so routes/dev.php is loaded explicitly.
 */
beforeEach(function () {
    $this->withoutVite();

    Route::middleware('web')->group(base_path('routes/dev.php'));
    Route::getRoutes()->refreshNameLookups();
});

it('renders the dashboard with stats, recent content and Quick Generate options', function () {
    $this->get('/dev/ui/dashboard?as=user')
        ->assertInertia(fn (Assert $page) => $page
            ->component('user/Dashboard')
            ->where('stats.available_credits', 37)
            ->where('stats.reserved_credits', 0)
            ->where('stats.total_generations', 48)
            ->where('stats.month_label', 'November 2026')
            ->has('recentContent', 5)
            ->has('quickGenerate.templates', 18)
            ->has('quickGenerate.systemTones', 5)
            ->has('quickGenerate.customTones', 3)
            ->where('quickGenerate.generationCost', 1)
            ->where('quickGenerate.promptMaxLength', 2000)
            ->where('outputOwner', null)
            ->where('ownerContent', null)
            ->where('generationTracking.active', null));
});

it('never sends template system prompts to the dashboard', function () {
    $this->get('/dev/ui/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->has('quickGenerate.templates.0', fn (Assert $template) => $template
                ->missing('system_prompt')
                ->etc()));
});

it('shows the running generation and its reserved credit', function () {
    $this->get('/dev/ui/dashboard?state=generation-running')
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.available_credits', 36)
            ->where('stats.reserved_credits', 1)
            ->where('outputOwner.status', 'streaming')
            ->where('generationTracking.active.id', '01JDGEN0000000000000000099'));
});

it('previews the unverified dashboard with an unverified user', function () {
    $this->get('/dev/ui/dashboard?state=unverified&as=user')
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.email_verified_at', null)
            ->where('credits.available', 0)
            ->where('recentContent', []));
});

it('flashes the verification result once', function (string $state, string $verification, string $toastType) {
    $this->get("/dev/ui/dashboard?state={$state}")
        ->assertInertia(fn (Assert $page) => $page
            ->hasFlash('verification', $verification)
            ->hasFlash('toast.type', $toastType));
})->with([
    ['empty', 'bonus-granted', 'success'],
    ['bonus-unavailable', 'bonus-unavailable', 'info'],
]);

it('shares maintenance with user pages from the preview toggle', function () {
    $this->get('/dev/ui/dashboard?maintenance=1')
        ->assertInertia(fn (Assert $page) => $page->where('maintenance.enabled', true));
});

it('maps the dashboard preview to the real /dashboard path', function () {
    $this->get('/dev/ui/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('preview.routes./dashboard', '/dev/ui/dashboard'));
});

it('sends recent content rows with what the list shows', function () {
    $this->get('/dev/ui/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->has('recentContent.0', fn (Assert $item) => $item
                ->hasAll(['id', 'title', 'language', 'created_at', 'template.name', 'template.icon'])
                ->etc()));
});

it('sends no recent content for a new account', function (string $state) {
    $this->get("/dev/ui/dashboard?state={$state}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('recentContent', [])
            ->where('stats.total_generations', 0));
})->with(['empty', 'unverified', 'bonus-unavailable']);

it('keeps the top-bar credits chip in step with the Available Credits card', function (string $state, int $available) {
    $this->get("/dev/ui/dashboard?state={$state}&as=user")
        ->assertInertia(fn (Assert $page) => $page
            ->where('credits.available', $available)
            ->where('stats.available_credits', $available));
})->with([['default', 37], ['generation-running', 36], ['empty', 20], ['bonus-unavailable', 0]]);
