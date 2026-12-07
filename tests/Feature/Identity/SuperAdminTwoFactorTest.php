<?php

use App\Domain\Identity\TwoFactorGate;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use PragmaRX\Google2FA\Google2FA;

function enrolledSuperAdmin(array $attributes = []): User
{
    $secret = app(TwoFactorAuthenticationProvider::class)->generateSecretKey();

    return User::factory()->superAdmin()->create([
        'two_factor_secret' => encrypt($secret),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-one', 'recovery-two'])),
        'two_factor_confirmed_at' => now(),
        ...$attributes,
    ]);
}

function currentCode(User $user): string
{
    return app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));
}

beforeEach(function () {
    Route::middleware(['web', 'auth', 'role:superadmin'])->get('/_test/area', fn () => 'ok');
});

describe('enrolled superadmin', function () {
    test('gets the challenge after the password and no session until a code is entered', function () {
        $admin = enrolledSuperAdmin();

        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));

        $this->assertGuest();
    });

    test('a valid code signs them in, opens the gate and records the login', function () {
        $admin = enrolledSuperAdmin();
        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password']);

        $this->post(route('two-factor.login.store'), ['code' => currentCode($admin)])->assertRedirect();

        $this->assertAuthenticatedAs($admin);
        $this->get('/_test/area')->assertOk();
        expect($admin->loginEvents()->count())->toBe(1);
    });

    test('a wrong code leaves them signed out', function () {
        $admin = enrolledSuperAdmin();
        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password']);

        $this->post(route('two-factor.login.store'), ['code' => '000000'])->assertSessionHasErrors('code');

        $this->assertGuest();
    });

    test('a recovery code works once', function () {
        $admin = enrolledSuperAdmin();
        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password']);
        $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-one'])->assertRedirect();
        $this->assertAuthenticatedAs($admin);
        $this->post(route('logout'));

        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password']);
        $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-one'])->assertSessionHasErrors('recovery_code');

        $this->assertGuest();
    });

    test('a sixth code attempt within a minute returns 429', function () {
        $admin = enrolledSuperAdmin();
        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password']);

        foreach (range(1, 5) as $i) {
            $this->post(route('two-factor.login.store'), ['code' => '000000']);
        }

        $this->post(route('two-factor.login.store'), ['code' => currentCode($admin)])->assertStatus(429);
    });

    test('is logged out when authenticated without having passed the challenge in this session', function () {
        $admin = enrolledSuperAdmin();

        $this->actingAs($admin)->get('/_test/area')->assertRedirect(route('login'));

        $this->assertGuest();
    });
});

describe('superadmin without 2FA', function () {
    test('logs in and reaches every page without a second factor', function () {
        $admin = User::factory()->superAdmin()->create();

        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect();

        $this->assertAuthenticatedAs($admin);
        $this->get('/_test/area')->assertOk();
        $this->get(route('dashboard'))->assertOk();
    });

    test('can turn 2FA on and is then challenged at the next login', function () {
        $admin = User::factory()->superAdmin()->create();
        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password']);

        $this->post(route('two-factor.enable'))->assertRedirect();
        $admin->refresh();
        expect($admin->two_factor_secret)->not->toBeNull()
            ->and($admin->two_factor_confirmed_at)->toBeNull();

        $this->getJson(route('two-factor.recovery-codes'))->assertOk()->assertJsonCount(8);
        $this->post(route('two-factor.confirm'), ['code' => currentCode($admin)])->assertRedirect();
        expect($admin->fresh()->two_factor_confirmed_at)->not->toBeNull();
        $this->get('/_test/area')->assertOk();

        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
    });

    test('a wrong setup code leaves 2FA unconfirmed and login unchallenged', function () {
        $admin = User::factory()->superAdmin()->create();
        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password']);
        $this->post(route('two-factor.enable'));

        $this->post(route('two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors();

        expect($admin->fresh()->two_factor_confirmed_at)->toBeNull();
        $this->get('/_test/area')->assertOk();
    });
});

describe('two-factor routes', function () {
    test('answer 403 for an ordinary user', function (string $method, string $route) {
        $user = User::factory()->create();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->{$method}(route($route))->assertForbidden();

        expect($user->fresh()->two_factor_secret)->toBeNull();
    })->with([
        'enable' => ['post', 'two-factor.enable'],
        'qr code' => ['get', 'two-factor.qr-code'],
        'recovery codes' => ['get', 'two-factor.recovery-codes'],
    ]);

    test('let a superadmin switch 2FA off after confirming the password', function () {
        $admin = enrolledSuperAdmin();

        $this->actingAs($admin)
            ->withSession([TwoFactorGate::SESSION_KEY => $admin->id, 'auth.password_confirmed_at' => time()])
            ->delete(route('two-factor.disable'))
            ->assertRedirect();

        expect($admin->fresh())
            ->two_factor_secret->toBeNull()
            ->two_factor_confirmed_at->toBeNull();

        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect();
        $this->assertAuthenticatedAs($admin);
    });

    test('do not let an ordinary user switch 2FA off', function () {
        $user = User::factory()->create();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('two-factor.disable'))->assertForbidden();
    });
});

test('an ordinary user is never asked for a second factor', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});
