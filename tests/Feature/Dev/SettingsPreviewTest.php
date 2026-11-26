<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Settings preview (A4). ?tab= is preview-only (D-020). Preview routes are never
 * registered while testing (D-012), so routes/dev.php is loaded explicitly.
 */
beforeEach(function () {
    $this->withoutVite();

    Route::middleware('web')->group(base_path('routes/dev.php'));
    Route::getRoutes()->refreshNameLookups();
});

it('opens the profile tab by default', function () {
    $this->get('/dev/ui/settings?as=user')
        ->assertInertia(fn (Assert $page) => $page
            ->component('user/Settings')
            ->where('tab', 'profile')
            ->where('googleEmail', 'thiri.aung@gmail.com')
            ->where('pendingEmailChange', null)
            ->where('theme', 'system'));
});

it('opens the requested tab and falls back to profile for unknown tabs', function (string $tab, string $expected) {
    $this->get("/dev/ui/settings?as=user&tab={$tab}")
        ->assertInertia(fn (Assert $page) => $page->where('tab', $expected));
})->with([
    ['email', 'email'],
    ['appearance', 'appearance'],
    ['nonsense', 'profile'],
]);

it('shows the two-factor tab to admins only', function (string $persona, string $expected) {
    $this->get("/dev/ui/settings?as={$persona}&tab=two-factor")
        ->assertInertia(fn (Assert $page) => $page->where('tab', $expected));
})->with([['admin', 'two-factor'], ['user', 'profile']]);

it('previews a pending email change', function () {
    $this->get('/dev/ui/settings?state=email-pending&tab=email')
        ->assertInertia(fn (Assert $page) => $page
            ->where('pendingEmailChange.email', 'thiri@shwecafe.com')
            ->has('pendingEmailChange.expires_at'));
});

it('previews the wrong current password error', function () {
    $this->get('/dev/ui/settings?state=password-error&tab=password')
        ->assertInertia(fn (Assert $page) => $page
            ->where('errors.current_password', 'The current password is incorrect.'));
});

it('previews a Google-only account', function () {
    $this->get('/dev/ui/settings?state=google-only&tab=password&as=user')
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.has_password', false)
            ->where('auth.user.has_google', true)
            ->where('googleEmail', 'htet.gg@gmail.com'));
});

it('maps the settings preview to the real /settings path', function () {
    $this->get('/dev/ui/settings')
        ->assertInertia(fn (Assert $page) => $page->where('preview.routes./settings', '/dev/ui/settings'));
});

it('sends the 2FA status to admins only', function (string $persona, bool $hasStatus) {
    $this->get("/dev/ui/settings?as={$persona}")
        ->assertInertia(fn (Assert $page) => $hasStatus
            ? $page->where('twoFactor.recoveryCodesLeft', 6)->where('twoFactor.recoveryCodesTotal', 8)
            : $page->where('twoFactor', null));
})->with([['admin', true], ['user', false]]);

it('sends the balance that deletion forfeits', function (string $persona, int $credits) {
    $this->get("/dev/ui/settings?as={$persona}&tab=delete-account")
        ->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'delete-account')
            ->where('account.credits', $credits)
            ->where('account.isLastActiveAdmin', false));
})->with([['user', 37], ['admin', 112]]);

it('previews the last active admin, who cannot delete the account', function () {
    $this->get('/dev/ui/settings?as=admin&state=last-admin&tab=delete-account')
        ->assertInertia(fn (Assert $page) => $page->where('account.isLastActiveAdmin', true));
});
