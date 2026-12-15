<?php

use App\Models\User;
use App\Notifications\ResetPasswordNotification as ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

test('security page is displayed', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Security')
            ->where('canManageTwoFactor', true)
            ->where('twoFactorEnabled', false),
        );
});

test('security page requires password confirmation when enabled', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    $user = User::factory()->create();

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $response = $this->actingAs($user)
        ->get(route('security.edit'));

    $response->assertRedirect(route('password.confirm'));
});

test('security page renders without two factor when feature is disabled', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    config(['fortify.features' => []]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Security')
            ->where('canManageTwoFactor', false)
            ->missing('twoFactorEnabled')
            ->missing('requiresConfirmation'),
        );
});

test('password can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('security.edit'));

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});

test('correct password must be provided to update password', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'wrong-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasErrors('current_password')
        ->assertRedirect(route('security.edit'));
});

test('changing the password ends other sessions and the remember cookie', function () {
    $user = User::factory()->create(['remember_token' => 'old-remember-token']);
    $other = User::factory()->create();
    DB::table('sessions')->insert([
        ['id' => 'other-browser', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
        ['id' => 'someone-else', 'user_id' => $other->id, 'payload' => '', 'last_activity' => time()],
    ]);

    $this->actingAs($user)->put(route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertSessionHasNoErrors();

    expect(DB::table('sessions')->where('user_id', $user->id)->pluck('id')->all())->not->toContain('other-browser')
        ->and(DB::table('sessions')->where('user_id', $other->id)->count())->toBe(1)
        ->and($user->refresh()->remember_token)->not->toBe('old-remember-token');
});

test('an unverified user can change their password', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->put(route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertSessionHasNoErrors();

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});

test('a Google-only user reaches the password page without confirming a password', function () {
    $user = User::factory()->create(['password' => null]);

    $this->actingAs($user)->get(route('security.edit'))->assertOk();
});

test('a Google-only user can ask for a link to set a first password', function () {
    Notification::fake();
    $user = User::factory()->create(['password' => null]);

    $this->actingAs($user)->post(route('user-password.setup'))->assertSessionHasNoErrors();

    Notification::assertSentTo($user, ResetPassword::class);
});

test('a user who has a password cannot use set a password', function () {
    Notification::fake();
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('user-password.setup'))->assertSessionHasErrors('password');

    Notification::assertNothingSent();
});

test('set a password is limited to 3 per hour', function () {
    Notification::fake();
    $user = User::factory()->create(['password' => null]);

    foreach (range(1, 3) as $ignored) {
        $this->actingAs($user)->post(route('user-password.setup'))->assertSessionHasNoErrors();
    }

    $this->actingAs($user)->post(route('user-password.setup'))->assertTooManyRequests();
});
