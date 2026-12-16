<?php

use App\Domain\Admin\SettingsRepository;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\SocialAccount;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

/*
 * The Settings page (HLD A6 U6) at /settings?tab=<name>, and the account flows its tabs start:
 * Google re-authentication that returns to the right tab, and deletion (HLD B1.4, D-041).
 */

function settingsGoogleUser(array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    SocialAccount::factory()->for($user)->create(['provider' => 'google', 'provider_user_id' => 'google-me', 'email' => 'me@gmail.com']);

    return $user;
}

function googleSignsInAs(string $googleId): void
{
    Socialite::fake('google', GoogleUser::fake(['id' => $googleId, 'email' => 'me@gmail.com']));
}

test('a guest is sent to the login', function () {
    $this->get(route('settings.edit'))->assertRedirect(route('login'));
});

test('opens the requested tab and falls back to Profile for an unknown one', function (string $tab, string $expected) {
    $this->actingAs(User::factory()->create())
        ->get('/settings?tab='.$tab)
        ->assertInertia(fn (Assert $page) => $page->component('user/Settings')->where('tab', $expected));
})->with([['email', 'email'], ['appearance', 'appearance'], ['delete-account', 'delete-account'], ['nonsense', 'profile']]);

test('sends the sign-in methods, the linked Google email, the theme and the balance', function () {
    $user = settingsGoogleUser(['password' => null, 'theme' => 'dark']);

    $this->actingAs($user)->get(route('settings.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.has_password', false)
            ->where('auth.user.has_google', true)
            ->missing('auth.user.password')
            ->where('googleEmail', 'me@gmail.com')
            ->where('googleReauthenticated', false)
            ->where('theme', 'dark')
            ->where('account.credits', 0)
            ->where('twoFactor', null));
});

test('an unverified user opens the page and its tabs', function () {
    $this->actingAs(User::factory()->unverified()->create())
        ->get('/settings?tab=email')
        ->assertInertia(fn (Assert $page) => $page->where('tab', 'email'));
});

test('a Google re-authentication returns to the tab that asked for it, with a toast', function () {
    $user = settingsGoogleUser(['password' => null]);
    $this->actingAs($user);

    $this->get(route('google.reauthenticate', ['tab' => 'email']));
    googleSignsInAs('google-me');
    $this->get(route('auth.google.callback'))->assertRedirect('/settings?tab=email');

    $this->get('/settings?tab=email')->assertInertia(fn (Assert $page) => $page
        ->where('googleReauthenticated', true)
        ->hasFlash('toast.message', 'Google sign-in confirmed. You can continue.'));
});

describe('deleting the account', function () {
    test('needs the typed word DELETE', function () {
        $user = User::factory()->create();

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password', 'confirmation' => 'delete'])
            ->assertSessionHasErrors('confirmation');

        expect($user->fresh()->status)->toBe(UserStatus::Active);
    });

    test('a Google-only user is sent to Google with a fresh login prompt, nothing deleted yet', function () {
        $user = settingsGoogleUser(['password' => null]);

        $response = $this->actingAs($user)
            ->delete(route('profile.destroy'), ['confirmation' => 'DELETE'], ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location');

        expect($response->headers->get('X-Inertia-Location'))->toContain('prompt=login');

        expect($user->fresh()->status)->toBe(UserStatus::Active);
    });

    test('a Google-only user is deleted when the same Google account comes back', function () {
        $user = settingsGoogleUser(['password' => null]);
        $this->actingAs($user)->delete(route('profile.destroy'), ['confirmation' => 'DELETE']);

        googleSignsInAs('google-me');
        $this->get(route('auth.google.callback'))->assertRedirect('/');

        $this->assertGuest();
        expect($user->fresh()->status)->toBe(UserStatus::Deleted);
    });

    test('a different Google account deletes nothing', function () {
        $user = settingsGoogleUser(['password' => null]);
        $this->actingAs($user)->delete(route('profile.destroy'), ['confirmation' => 'DELETE']);

        googleSignsInAs('google-someone-else');
        $this->get(route('auth.google.callback'))
            ->assertRedirect('/settings?tab=delete-account')
            ->assertSessionHasErrors('google');

        $this->assertAuthenticatedAs($user);
        expect($user->fresh()->status)->toBe(UserStatus::Active);
    });

    test('the Google round trip counts for 5 minutes only', function () {
        $user = settingsGoogleUser(['password' => null]);
        $this->actingAs($user)->delete(route('profile.destroy'), ['confirmation' => 'DELETE']);
        $this->travel(6)->minutes();

        googleSignsInAs('google-me');
        $this->get(route('auth.google.callback'));

        expect($user->fresh()->status)->toBe(UserStatus::Active);
    });

    test('maintenance switched on during the Google round trip still blocks the deletion', function () {
        $user = settingsGoogleUser(['password' => null]);
        $this->actingAs($user)->delete(route('profile.destroy'), ['confirmation' => 'DELETE']);
        app(SettingsRepository::class)->update('maintenance', ['enabled' => true, 'message' => 'Back soon.']);

        googleSignsInAs('google-me');
        $this->get(route('auth.google.callback'))->assertSessionHasErrors(['google' => 'Back soon.']);

        expect($user->fresh()->status)->toBe(UserStatus::Active);
    });

    test('a Google-only user is refused during maintenance before going to Google', function () {
        app(SettingsRepository::class)->update('maintenance', ['enabled' => true, 'message' => 'Back soon.']);
        $user = settingsGoogleUser(['password' => null]);

        $this->actingAs($user)->delete(route('profile.destroy'), ['confirmation' => 'DELETE'])
            ->assertSessionHasErrors(['confirmation' => 'Back soon.']);
    });
});
