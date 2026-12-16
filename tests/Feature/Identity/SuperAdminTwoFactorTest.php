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

/** Reads the waiting secret from the setup page the way the admin's app would (the QR key). */
function setupSecretFromPage(object $test): string
{
    $secret = null;

    $test->get('/auth?mode=two-factor-setup')->assertInertia(function ($page) use (&$secret) {
        $page->where('mode', 'two-factor-setup');
        $secret = str_replace(' ', '', $page->toArray()['props']['twoFactor']['secret']);
    });

    return $secret;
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

    test('can turn 2FA on from Settings and is then challenged at the next login', function () {
        $admin = User::factory()->superAdmin()->create();
        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password']);

        $this->post(route('settings.two-factor.store'))->assertRedirect('/auth?mode=two-factor-setup');
        expect($admin->fresh()->two_factor_secret)->toBeNull();

        $secret = setupSecretFromPage($this);
        $this->postJson(route('settings.two-factor.confirm'), ['code' => app(Google2FA::class)->getCurrentOtp($secret)])
            ->assertOk()->assertJsonCount(8, 'recoveryCodes');
        expect($admin->fresh()->two_factor_confirmed_at)->not->toBeNull();
        $this->get('/_test/area')->assertOk();

        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
    });

    test('a wrong setup code leaves 2FA off and login unchallenged', function () {
        $admin = User::factory()->superAdmin()->create();
        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password']);
        $this->post(route('settings.two-factor.store'));

        $this->postJson(route('settings.two-factor.confirm'), ['code' => '000000'])->assertJsonValidationErrors('code');

        expect($admin->fresh()->two_factor_confirmed_at)->toBeNull();
        $this->get('/_test/area')->assertOk();
    });
});

describe('two-factor routes', function () {
    test('answer 403 for everyone, so 2FA is managed only through Settings', function (string $method, string $route) {
        $user = User::factory()->create();
        $admin = User::factory()->superAdmin()->create();

        foreach ([$user, $admin] as $account) {
            $this->actingAs($account)->withSession(['auth.password_confirmed_at' => time()])
                ->{$method}(route($route))->assertForbidden();

            expect($account->fresh()->two_factor_secret)->toBeNull();
        }
    })->with([
        'enable' => ['post', 'two-factor.enable'],
        'confirm' => ['post', 'two-factor.confirm'],
        'qr code' => ['get', 'two-factor.qr-code'],
        'secret key' => ['get', 'two-factor.secret-key'],
        'recovery codes' => ['get', 'two-factor.recovery-codes'],
        'regenerate recovery codes' => ['post', 'two-factor.regenerate-recovery-codes'],
        'disable' => ['delete', 'two-factor.disable'],
    ]);

    test('let a superadmin switch 2FA off from Settings with the password', function () {
        $admin = enrolledSuperAdmin();

        $this->actingAs($admin)
            ->withSession([TwoFactorGate::SESSION_KEY => $admin->id])
            ->deleteJson(route('settings.two-factor.destroy'), ['password' => 'password'])
            ->assertOk();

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

        $this->actingAs($user)->deleteJson(route('settings.two-factor.destroy'), ['password' => 'password'])->assertForbidden();
    });
});

test('an ordinary user is never asked for a second factor', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});
