<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Auth page preview (A2). Preview routes are never registered while testing
 * (D-012), so routes/dev.php is loaded explicitly.
 */
beforeEach(function () {
    $this->withoutVite();

    Route::middleware('web')->group(base_path('routes/dev.php'));
    Route::getRoutes()->refreshNameLookups();
});

it('opens the login mode by default', function () {
    $this->get('/dev/ui/auth?as=guest')
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/Auth')
            ->where('mode', 'login')
            ->where('settings.site_name', 'Wordcraft')
            ->where('settings.registration_enabled', true)
            ->where('notice', null)
            ->where('twoFactor', null));
});

it('opens the mode given in the query string and keeps the intended page', function () {
    $this->get('/dev/ui/auth?mode=register&intended=/billing?package=2')
        ->assertInertia(fn (Assert $page) => $page
            ->where('mode', 'register')
            ->where('intended', '/billing?package=2'));
});

it('maps each preview state to its mode', function (string $state, string $mode) {
    $this->get("/dev/ui/auth?state={$state}")
        ->assertInertia(fn (Assert $page) => $page->where('mode', $mode));
})->with([
    ['login-invalid', 'login'],
    ['login-suspended', 'login'],
    ['registration-closed', 'register'],
    ['google-link', 'google-link'],
    ['reset-expired', 'reset'],
    ['verification-expired', 'verification-expired'],
    ['two-factor-setup', 'two-factor-setup'],
    ['two-factor', 'two-factor'],
]);

it('sends login and register errors as validation errors', function () {
    $this->get('/dev/ui/auth?state=login-invalid')
        ->assertInertia(fn (Assert $page) => $page
            ->where('errors.email', "These credentials don't match our records."));

    $this->get('/dev/ui/auth?state=register-errors')
        ->assertInertia(fn (Assert $page) => $page
            ->has('errors', 3)
            ->where('errors.password_confirmation', "Passwords don't match."));
});

it('shows the suspension notice instead of a field error', function () {
    $this->get('/dev/ui/auth?state=login-suspended')
        ->assertInertia(fn (Assert $page) => $page
            ->where('notice.kind', 'suspended')
            ->where('notice.title', 'Account suspended until 30 Nov 2026'));
});

it('closes registration in its preview state', function () {
    $this->get('/dev/ui/auth?state=registration-closed')
        ->assertInertia(fn (Assert $page) => $page->where('settings.registration_enabled', false));
});

it('provides reset, verification and Google-link details', function () {
    $this->get('/dev/ui/auth?state=reset')
        ->assertInertia(fn (Assert $page) => $page
            ->where('email', 'thiri.aung@example.com')
            ->where('resetToken', 'preview-reset-token')
            ->where('resetLinkExpired', false));

    $this->get('/dev/ui/auth?state=reset-expired')
        ->assertInertia(fn (Assert $page) => $page->where('resetLinkExpired', true));
});

it('provides two-factor enrolment data only while setting up', function () {
    $this->get('/dev/ui/auth?state=two-factor-setup&as=admin')
        ->assertInertia(fn (Assert $page) => $page
            ->where('twoFactor.secret', 'JBSW Y3DP EHPK 3PXP')
            ->where('twoFactor.qrSvg', fn (string $svg) => str_starts_with($svg, '<svg')));

    $this->get('/dev/ui/auth?state=two-factor&as=admin')
        ->assertInertia(fn (Assert $page) => $page->where('twoFactor', null));
});

it('flashes the password-updated toast', function () {
    $this->get('/dev/ui/auth?state=password-updated')
        ->assertInertia(fn (Assert $page) => $page
            ->where('mode', 'login')
            ->hasFlash('toast.type', 'success'));
});

it('falls back to login for an unknown state or mode', function () {
    $this->get('/dev/ui/auth?state=bogus&mode=nope')
        ->assertInertia(fn (Assert $page) => $page->where('mode', 'login'));
});

it('maps the auth preview to the real /auth path', function () {
    $this->get('/dev/ui/auth')
        ->assertInertia(fn (Assert $page) => $page->where('preview.routes./auth', '/dev/ui/auth'));
});
