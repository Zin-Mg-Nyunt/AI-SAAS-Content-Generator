<?php

use App\Domain\Admin\SettingsRepository;
use App\Domain\Identity\PendingGoogleLink;
use App\Models\User;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

it('opens each guest mode of /auth with the public settings only', function (string $mode) {
    app(SettingsRepository::class)->update('registration', ['enabled' => false]);

    $this->get("/auth?mode={$mode}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/Auth')
            ->where('mode', $mode)
            ->where('settings.registration_enabled', false)
            ->has('settings', 5)
            ->where('notice', null)
            ->where('twoFactor', null));
})->with(['login', 'register', 'forgot']);

it('falls back to login for an unknown mode, and for modes that need a waiting step', function (string $mode) {
    $this->get("/auth?mode={$mode}")
        ->assertInertia(fn (Assert $page) => $page->where('mode', 'login'));
})->with(['nonsense', 'two-factor', 'google-link', 'two-factor-setup']);

it('sends signed-in visitors home: users to the dashboard, the superadmin to /admin', function () {
    $this->actingAs(User::factory()->create())->get('/auth?mode=login')->assertRedirect('/dashboard');

    auth()->logout();

    $this->actingAs(User::factory()->superAdmin()->create())->get('/auth?mode=register')->assertRedirect('/admin');
});

it('shows the expired verification link to the signed-in owner with their email', function () {
    $user = User::factory()->unverified()->create(['email' => 'owner@example.com']);

    $this->actingAs($user)->get('/auth?mode=verification-expired')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('mode', 'verification-expired')
            ->where('email', 'owner@example.com'));
});

it('keeps a local intended page for after login, and ignores other hosts', function () {
    $this->get('/auth?mode=login&intended='.urlencode('/generate?template=facebook-post'))
        ->assertInertia(fn (Assert $page) => $page->where('intended', '/generate?template=facebook-post'))
        ->assertSessionHas('url.intended', '/generate?template=facebook-post');

    $this->flushSession();

    foreach (['https://evil.example/x', '//evil.example/x', '/\\evil.example'] as $outside) {
        $this->get('/auth?mode=login&intended='.urlencode($outside))
            ->assertInertia(fn (Assert $page) => $page->where('intended', null))
            ->assertSessionMissing('url.intended');
    }
});

it('lands on the intended page after logging in', function () {
    $user = User::factory()->create();

    $this->get('/auth?mode=login&intended='.urlencode('/billing?package=2'));

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/billing?package=2');
});

it('opens the reset mode only with a valid token, and shows an expired link otherwise', function () {
    $user = User::factory()->create(['email' => 'reset@example.com']);
    $token = Password::broker()->createToken($user);

    $this->get('/auth?'.http_build_query(['mode' => 'reset', 'token' => $token, 'email' => 'reset@example.com']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('mode', 'reset')
            ->where('email', 'reset@example.com')
            ->where('resetToken', $token)
            ->where('resetLinkExpired', false));

    $this->get('/auth?'.http_build_query(['mode' => 'reset', 'token' => 'wrong', 'email' => 'reset@example.com']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('resetToken', null)
            ->where('resetLinkExpired', true));
});

it('shows the Google link form with the waiting account email', function () {
    $user = User::factory()->create(['email' => 'linked@example.com']);

    $this->withSession([PendingGoogleLink::SESSION_KEY => [
        'user_id' => $user->id,
        'provider_user_id' => 'google-1',
        'email' => 'linked@example.com',
        'password_proven' => false,
    ]])->get('/auth?mode=google-link')
        ->assertInertia(fn (Assert $page) => $page
            ->where('mode', 'google-link')
            ->where('email', 'linked@example.com'));
});

it('opens the 2FA step after the password, and drops the half-finished login when leaving it', function () {
    $admin = User::factory()->superAdmin()->withTwoFactor()->create();

    $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));

    $this->get('/auth?mode=two-factor')
        ->assertInertia(fn (Assert $page) => $page->where('mode', 'two-factor'));

    $this->get('/auth?mode=login')->assertSessionMissing('login.id');
    $this->get('/auth?mode=two-factor')
        ->assertInertia(fn (Assert $page) => $page->where('mode', 'login'));
});

it('shows a suspension as a notice above the login form', function () {
    $user = User::factory()->suspended()->create();

    $this->from('/auth?mode=login')
        ->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');

    $this->get('/auth?mode=login')
        ->assertInertia(fn (Assert $page) => $page
            ->where('notice.kind', 'suspended')
            ->where('notice.title', rtrim($user->suspensionMessage(), '.')));
});
