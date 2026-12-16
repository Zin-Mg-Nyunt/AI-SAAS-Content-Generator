<?php

use App\Domain\Admin\Models\AdminActivityLog;
use App\Domain\Identity\TwoFactorEnrolment;
use App\Domain\Identity\TwoFactorGate;
use App\Models\User;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use PragmaRX\Google2FA\Google2FA;

/*
 * Settings → Two-Factor (HLD A5, U6, D-040): optional 2FA for the superadmin. The secret waits
 * in the session until a code from the device is confirmed, so an abandoned setup never changes
 * the account or ends the session.
 */

function adminWithTwoFactor(): User
{
    $secret = app(TwoFactorAuthenticationProvider::class)->generateSecretKey();

    return User::factory()->superAdmin()->create([
        'two_factor_secret' => encrypt($secret),
        'two_factor_recovery_codes' => encrypt(json_encode(['code-one', 'code-two', 'code-three'])),
        'two_factor_confirmed_at' => now()->subDay(),
    ]);
}

function otp(string $secret): string
{
    return app(Google2FA::class)->getCurrentOtp($secret);
}

function accountSecret(User $user): string
{
    return decrypt($user->fresh()->two_factor_secret);
}

/** Signs the enrolled admin in for this test session, past the 2FA gate. */
function signInPastGate(object $test, User $admin): void
{
    $test->actingAs($admin)->withSession([TwoFactorGate::SESSION_KEY => $admin->id, 'auth.password_confirmed_at' => time()]);
}

beforeEach(function () {
    // Each verify() remembers the code it accepted; tests reuse codes within the same 30 s.
    Cache::flush();
    Route::middleware(['web', 'auth'])->get('/_test/page', fn () => 'ok');
});

describe('the Settings page', function () {
    test('shows the superadmin the 2FA status with the unused recovery codes', function () {
        $admin = adminWithTwoFactor();
        signInPastGate($this, $admin);

        $this->get(route('settings.edit', ['tab' => 'two-factor']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('user/Settings')
                ->where('tab', 'two-factor')
                ->where('twoFactor', ['enabled' => true, 'recoveryCodesLeft' => 3, 'recoveryCodesTotal' => 8]));
    });

    test('counts a used recovery code as gone', function () {
        $admin = adminWithTwoFactor();
        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password']);
        $this->post(route('two-factor.login.store'), ['recovery_code' => 'code-two'])->assertRedirect();

        expect($admin->fresh()->recoveryCodes())->toBe(['code-one', 'code-three']);
    });
});

describe('turning 2FA on', function () {
    test('needs a recent password confirmation', function () {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)->post(route('settings.two-factor.store'))->assertRedirect(route('password.confirm'));
    });

    test('shows the setup page only while a setup is waiting', function () {
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

        $this->get('/auth?mode=two-factor-setup')->assertRedirect('/settings?tab=two-factor');

        $this->post(route('settings.two-factor.store'));
        $this->get('/auth?mode=two-factor-setup')->assertInertia(fn (Assert $page) => $page
            ->where('mode', 'two-factor-setup')
            ->where('twoFactor.qrSvg', fn (string $svg) => str_starts_with($svg, '<svg')));
    });

    test('an abandoned setup changes nothing and the session stays signed in', function () {
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);
        $this->post(route('settings.two-factor.store'));

        $this->get('/_test/page')->assertOk();
        expect($admin->fresh())->two_factor_secret->toBeNull()->two_factor_confirmed_at->toBeNull();

        $this->travel(TwoFactorEnrolment::MAX_AGE_MINUTES + 1)->minutes();
        $this->postJson(route('settings.two-factor.confirm'), ['code' => '123456'])->assertJsonValidationErrors('code');
        expect($admin->fresh()->two_factor_confirmed_at)->toBeNull();
    });

    test('is refused when 2FA is already on', function () {
        $admin = adminWithTwoFactor();
        signInPastGate($this, $admin);
        $secretBefore = accountSecret($admin);

        $this->post(route('settings.two-factor.store'))->assertRedirect('/settings?tab=two-factor');

        expect(accountSecret($admin))->toBe($secretBefore);
    });
});

describe('regenerating recovery codes', function () {
    test('needs a current code, then replaces every code and is audited', function () {
        $admin = adminWithTwoFactor();
        signInPastGate($this, $admin);

        $this->postJson(route('settings.two-factor.recovery-codes'), ['code' => '000000'])->assertJsonValidationErrors('code');
        expect($admin->fresh()->recoveryCodes())->toBe(['code-one', 'code-two', 'code-three']);

        $codes = $this->postJson(route('settings.two-factor.recovery-codes'), ['code' => otp(accountSecret($admin))])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->json('recoveryCodes');

        expect($codes)->toHaveCount(8)
            ->and($admin->fresh()->recoveryCodes())->toBe($codes)
            ->and(AdminActivityLog::query()->where('action', 'admin.two_factor_recovery_codes_regenerated')->count())->toBe(1);
    });
});

describe('setting up a new device', function () {
    test('needs a current code first', function () {
        $admin = adminWithTwoFactor();
        signInPastGate($this, $admin);

        $this->postJson(route('settings.two-factor.device'), ['code' => '000000'])->assertJsonValidationErrors('code');
    });

    test('replaces the secret only once the new device confirms a code, keeping the recovery codes', function () {
        $admin = adminWithTwoFactor();
        signInPastGate($this, $admin);
        $oldSecret = accountSecret($admin);

        $setup = $this->postJson(route('settings.two-factor.device'), ['code' => otp($oldSecret)])->assertOk()->json('setup');
        $newSecret = str_replace(' ', '', $setup['secret']);
        expect(accountSecret($admin))->toBe($oldSecret);

        $this->postJson(route('settings.two-factor.device.confirm'), ['code' => otp($newSecret)])->assertOk();

        expect(accountSecret($admin))->toBe($newSecret)
            ->and($admin->fresh()->recoveryCodes())->toBe(['code-one', 'code-two', 'code-three']);
        $this->get('/_test/page')->assertOk();
    });

    test('an abandoned new-device setup keeps 2FA on with the old device and the session signed in', function () {
        $admin = adminWithTwoFactor();
        signInPastGate($this, $admin);
        $oldSecret = accountSecret($admin);
        $this->postJson(route('settings.two-factor.device'), ['code' => otp($oldSecret)])->assertOk();

        $this->get('/_test/page')->assertOk();
        expect($admin->fresh()->two_factor_confirmed_at)->not->toBeNull()
            ->and(accountSecret($admin))->toBe($oldSecret);

        $this->post(route('logout'));
        Cache::flush();
        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
        $this->post(route('two-factor.login.store'), ['code' => otp($oldSecret)])->assertRedirect();
        $this->assertAuthenticatedAs($admin);
    });

    test('a code from the old device does not confirm the new one', function () {
        $admin = adminWithTwoFactor();
        signInPastGate($this, $admin);
        $oldSecret = accountSecret($admin);
        $this->postJson(route('settings.two-factor.device'), ['code' => otp($oldSecret)]);
        Cache::flush();

        $this->postJson(route('settings.two-factor.device.confirm'), ['code' => otp($oldSecret)])->assertJsonValidationErrors('code');

        expect(accountSecret($admin))->toBe($oldSecret);
    });

    test('is refused when 2FA was turned off meanwhile, so it never turns 2FA back on silently', function () {
        $admin = adminWithTwoFactor();
        signInPastGate($this, $admin);
        $setup = $this->postJson(route('settings.two-factor.device'), ['code' => otp(accountSecret($admin))])->json('setup');
        $this->deleteJson(route('settings.two-factor.destroy'), ['password' => 'password'])->assertOk();

        $this->postJson(route('settings.two-factor.device.confirm'), ['code' => otp(str_replace(' ', '', $setup['secret']))])
            ->assertJsonValidationErrors('code');

        expect($admin->fresh())->two_factor_secret->toBeNull()->two_factor_confirmed_at->toBeNull();
    });
});

describe('turning 2FA off', function () {
    test('needs the account password typed again, even right after a password confirmation', function () {
        $admin = adminWithTwoFactor();
        signInPastGate($this, $admin);

        $this->deleteJson(route('settings.two-factor.destroy'))->assertJsonValidationErrors('password');
        $this->deleteJson(route('settings.two-factor.destroy'), ['password' => 'wrong-password'])->assertJsonValidationErrors('password');

        expect($admin->fresh()->two_factor_confirmed_at)->not->toBeNull();

        $this->deleteJson(route('settings.two-factor.destroy'), ['password' => 'password'])->assertOk();
        expect(AdminActivityLog::query()->where('action', 'admin.two_factor_disabled')->count())->toBe(1);
        $this->get('/_test/page')->assertOk();
    });
});

test('every Settings 2FA endpoint answers 403 to an ordinary user', function (string $method, string $route) {
    $user = User::factory()->create();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->{$method}(route($route), ['code' => '123456', 'password' => 'password'])->assertForbidden();
})->with([
    ['post', 'settings.two-factor.store'],
    ['postJson', 'settings.two-factor.confirm'],
    ['postJson', 'settings.two-factor.recovery-codes'],
    ['postJson', 'settings.two-factor.device'],
    ['postJson', 'settings.two-factor.device.confirm'],
    ['deleteJson', 'settings.two-factor.destroy'],
]);

test('code checks are limited to 5 a minute', function () {
    $admin = adminWithTwoFactor();
    signInPastGate($this, $admin);

    foreach (range(1, 5) as $ignored) {
        $this->postJson(route('settings.two-factor.recovery-codes'), ['code' => '000000'])->assertStatus(422);
    }

    $this->postJson(route('settings.two-factor.recovery-codes'), ['code' => otp(accountSecret($admin))])->assertTooManyRequests();
});

test('recovery codes and secrets never reach the log or the activity log', function () {
    $logged = [];
    Log::listen(function (MessageLogged $message) use (&$logged): void {
        $logged[] = $message->message.json_encode($message->context);
    });
    $admin = adminWithTwoFactor();
    signInPastGate($this, $admin);

    $codes = $this->postJson(route('settings.two-factor.recovery-codes'), ['code' => otp(accountSecret($admin))])->json('recoveryCodes');
    Cache::flush(); // the same code can't be used twice
    $setup = $this->postJson(route('settings.two-factor.device'), ['code' => otp(accountSecret($admin))])->json('setup');
    $secret = str_replace(' ', '', $setup['secret']);

    $recorded = implode("\n", $logged).json_encode(AdminActivityLog::query()->get()->toArray());
    expect($recorded)->not->toContain($codes[0])->not->toContain($secret);
});
