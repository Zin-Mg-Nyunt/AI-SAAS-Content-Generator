<?php

use App\Domain\Admin\SettingsRepository;
use App\Domain\Identity\Enums\LoginEventType;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\SocialAccount;
use App\Domain\Identity\PendingGoogleLink;
use App\Domain\Identity\TwoFactorGate;
use App\Http\Controllers\Auth\GoogleLoginController;
use App\Models\User;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as GoogleUser;
use PragmaRX\Google2FA\Google2FA;

function fakeGoogle(array $attributes = []): void
{
    Socialite::fake('google', GoogleUser::fake([
        'id' => 'google-123',
        'name' => 'Google Person',
        'email' => 'person@example.com',
        'email_verified' => true,
        ...$attributes,
    ]));
}

function linkedTo(User $user, string $googleId = 'google-123'): SocialAccount
{
    return SocialAccount::factory()->for($user)->create([
        'provider' => 'google',
        'provider_user_id' => $googleId,
        'email' => $user->email,
    ]);
}

function googleTwoFactorAdmin(): User
{
    return User::factory()->superAdmin()->create([
        'two_factor_secret' => encrypt(app(TwoFactorAuthenticationProvider::class)->generateSecretKey()),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-one'])),
        'two_factor_confirmed_at' => now(),
    ]);
}

test('the redirect route sends the guest to Google', function () {
    fakeGoogle();

    $this->get(route('auth.google.redirect'))->assertRedirect('https://socialite.fake/google/authorize');
});

describe('linked Google account', function () {
    test('signs its user in and records a google login event', function () {
        $user = User::factory()->create();
        linkedTo($user);
        fakeGoogle(['email' => $user->email]);

        $this->get(route('auth.google.callback'))->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        expect($user->loginEvents()->sole()->type)->toBe(LoginEventType::Google);
    });

    test('a suspended user is refused with the suspension message', function () {
        $user = User::factory()->suspended()->create();
        linkedTo($user);
        fakeGoogle();

        $this->get(route('auth.google.callback'))
            ->assertRedirect('/auth?mode=login')
            ->assertSessionHasErrors(['email' => $user->suspensionMessage()]);

        $this->assertGuest();
    });

    test('a deleted account is refused', function () {
        $user = User::factory()->create(['status' => UserStatus::Deleted]);
        linkedTo($user);
        fakeGoogle();

        $this->get(route('auth.google.callback'))->assertSessionHasErrors(['email' => GoogleLoginController::FAILED_MESSAGE]);

        $this->assertGuest();
    });

    test('a superadmin without 2FA is signed in and sent to /admin', function () {
        $admin = User::factory()->superAdmin()->create();
        linkedTo($admin);
        fakeGoogle();

        $this->get(route('auth.google.callback'))->assertRedirect('/admin');

        $this->assertAuthenticatedAs($admin);
    });

    test('a superadmin with 2FA gets the challenge, and a valid code signs them in as a google login', function () {
        $admin = googleTwoFactorAdmin();
        linkedTo($admin);
        fakeGoogle();

        $this->get(route('auth.google.callback'))->assertRedirect('/auth?mode=two-factor');
        $this->assertGuest();

        $code = app(Google2FA::class)->getCurrentOtp(decrypt($admin->two_factor_secret));
        $this->post(route('two-factor.login.store'), ['code' => $code])->assertRedirect();

        $this->assertAuthenticatedAs($admin);
        expect(session(TwoFactorGate::SESSION_KEY))->toBe($admin->id)
            ->and(session('auth.password_confirmed_at'))->toBeNull()
            ->and($admin->loginEvents()->sole()->type)->toBe(LoginEventType::Google);
    });
});

describe('new Google account', function () {
    test('creates a verified Google-only user, fires Verified and signs them in', function () {
        Event::fake([Verified::class]);
        fakeGoogle(['email' => '  Person@Example.COM ']);

        $this->get(route('auth.google.callback'))->assertRedirect(route('dashboard', absolute: false));

        $user = User::query()->where('email', 'person@example.com')->sole();
        expect($user->password)->toBeNull()
            ->and($user->name)->toBe('Google Person')
            ->and($user->hasVerifiedEmail())->toBeTrue()
            ->and($user->socialAccounts()->sole()->provider_user_id)->toBe('google-123');
        $this->assertAuthenticatedAs($user);
        Event::assertDispatched(Verified::class, fn (Verified $event) => $event->user->is($user));
    });

    test('with an unverified Google email starts unverified and gets the verification email', function () {
        Notification::fake();
        Event::fake([Verified::class]);
        fakeGoogle(['email_verified' => false]);

        $this->get(route('auth.google.callback'));

        $user = User::query()->where('email', 'person@example.com')->sole();
        expect($user->hasVerifiedEmail())->toBeFalse();
        Event::assertNotDispatched(Verified::class);
        Notification::assertSentTo($user, QueuedVerifyEmail::class);
    });

    test('is refused while registration is closed', function (string $group) {
        app(SettingsRepository::class)->update($group, ['enabled' => $group === 'maintenance']);
        fakeGoogle();

        $this->get(route('auth.google.callback'))->assertSessionHasErrors(['email' => 'Registration is closed.']);

        expect(User::query()->count())->toBe(0);
        $this->assertGuest();
    })->with(['registration switched off' => 'registration', 'maintenance on' => 'maintenance']);

    test('an existing linked user still signs in during maintenance', function () {
        $user = User::factory()->create();
        linkedTo($user);
        app(SettingsRepository::class)->update('maintenance', ['enabled' => true]);
        fakeGoogle();

        $this->get(route('auth.google.callback'));

        $this->assertAuthenticatedAs($user);
    });
});

describe('Google email that belongs to an existing account', function () {
    test('is not linked or signed in, and waits for the password', function () {
        $user = User::factory()->create(['email' => 'person@example.com']);
        fakeGoogle();

        $this->get(route('auth.google.callback'))->assertRedirect('/auth?mode=google-link');

        $this->assertGuest();
        expect($user->socialAccounts()->count())->toBe(0)
            ->and(session(PendingGoogleLink::SESSION_KEY.'.user_id'))->toBe($user->id);
    });

    test('is linked after the owner logs in with the password in the same session', function () {
        $user = User::factory()->create(['email' => 'person@example.com']);
        fakeGoogle();
        $this->get(route('auth.google.callback'));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHas('status', 'google-linked');

        $this->assertAuthenticatedAs($user);
        expect($user->socialAccounts()->sole()->provider_user_id)->toBe('google-123')
            ->and(session(PendingGoogleLink::SESSION_KEY))->toBeNull()
            ->and($user->loginEvents()->sole()->type)->toBe(LoginEventType::Login);
    });

    test('is linked for a superadmin with 2FA only after the challenge', function () {
        $admin = googleTwoFactorAdmin();
        $admin->update(['email' => 'person@example.com']);
        fakeGoogle();
        $this->get(route('auth.google.callback'));

        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));
        expect($admin->socialAccounts()->count())->toBe(0);

        $code = app(Google2FA::class)->getCurrentOtp(decrypt($admin->two_factor_secret));
        $this->post(route('two-factor.login.store'), ['code' => $code]);

        expect($admin->socialAccounts()->count())->toBe(1);
    });

    test('is not linked after a wrong password', function () {
        $user = User::factory()->create(['email' => 'person@example.com']);
        fakeGoogle();
        $this->get(route('auth.google.callback'));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password']);

        expect($user->socialAccounts()->count())->toBe(0);
    });

    test('is not linked to a different account that logs in', function () {
        User::factory()->create(['email' => 'person@example.com']);
        $other = User::factory()->create();
        fakeGoogle();
        $this->get(route('auth.google.callback'));

        $this->post(route('login.store'), ['email' => $other->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($other);
        expect(SocialAccount::query()->count())->toBe(0);
    });

    test('waits without a time limit until the session ends', function () {
        $user = User::factory()->create(['email' => 'person@example.com']);
        fakeGoogle();
        $this->get(route('auth.google.callback'));

        $this->travel(1)->days();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        expect($user->socialAccounts()->count())->toBe(1);
    });
});

test('a failed Google round trip returns to the login with a message', function () {
    Socialite::fake('google', fn () => throw new InvalidStateException);

    $this->get(route('auth.google.callback'))
        ->assertRedirect('/auth?mode=login')
        ->assertSessionHasErrors(['email' => GoogleLoginController::FAILED_MESSAGE]);

    $this->assertGuest();
});

test('the callback is limited to 10 requests per minute per IP', function () {
    Socialite::fake('google', fn () => throw new InvalidStateException);

    foreach (range(1, 10) as $attempt) {
        $this->get(route('auth.google.callback'));
    }

    $this->get(route('auth.google.callback'))->assertTooManyRequests();
});

test('a signed-in user cannot use the Google routes', function () {
    fakeGoogle();

    $this->actingAs(User::factory()->create())
        ->get(route('auth.google.callback'))
        ->assertRedirect();

    expect(User::query()->count())->toBe(1);
});
