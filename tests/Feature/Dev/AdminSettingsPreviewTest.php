<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Admin Settings preview (A12). Preview routes are never registered while
 * testing (D-012).
 */
beforeEach(function () {
    $this->withoutVite();

    Route::middleware('web')->group(base_path('routes/dev.php'));
    Route::getRoutes()->refreshNameLookups();
});

it('renders every tab and falls back to General', function (string $tab, string $expected) {
    $this->get("/dev/ui/admin/settings?tab={$tab}")
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Settings')
            ->where('auth.user.role', 'admin')
            ->where('tab', $expected)
            ->where('settings.credits.signup_bonus', 20)
            ->where('settings.credits.generation_cost', 1));
})->with([
    ['general', 'general'],
    ['registration', 'registration'],
    ['credits', 'credits'],
    ['email', 'email'],
    ['maintenance', 'maintenance'],
    ['unknown', 'general'],
]);

it('sends only the sender, no SMTP server settings', function () {
    $email = $this->get('/dev/ui/admin/settings?tab=email')->viewData('page')['props']['settings']['email'];

    expect(array_keys($email))->toBe(['from_name', 'from_address']);
});

it('shows an unconfigured install and the maintenance flag', function () {
    $this->get('/dev/ui/admin/settings?state=unconfigured&maintenance=1')
        ->assertInertia(fn (Assert $page) => $page
            ->where('settings.email.from_address', '')
            ->where('settings.general.support_email', null)
            ->where('settings.maintenance.enabled', true));
});
