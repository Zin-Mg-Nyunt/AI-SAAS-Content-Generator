<?php

use App\Domain\Admin\SettingsRepository;
use App\Models\User;
use App\Notifications\ResetPasswordNotification as ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

test('the settings page opens the password tab without a password confirmation', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('settings.edit', ['tab' => 'password']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('user/Settings')
            ->where('tab', 'password')
            ->where('auth.user.has_password', true)
            ->where('auth.user.has_google', false),
        );
});

test('an ordinary user gets no two-factor status and no two-factor tab', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('settings.edit', ['tab' => 'two-factor']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'profile')
            ->where('twoFactor', null),
        );
});

test('a superadmin gets no delete-account tab', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)
        ->get(route('settings.edit', ['tab' => 'delete-account']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'profile')
            ->where('twoFactor.enabled', false),
        );
});

test('password can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from('/settings?tab=password')
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/settings?tab=password');

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});

test('correct password must be provided to update password', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from('/settings?tab=password')
        ->put(route('user-password.update'), [
            'current_password' => 'wrong-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasErrors('current_password')
        ->assertRedirect('/settings?tab=password');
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

test('a Google-only user reaches the password tab without confirming a password', function () {
    $user = User::factory()->create(['password' => null]);

    $this->actingAs($user)->get(route('settings.edit', ['tab' => 'password']))
        ->assertInertia(fn (Assert $page) => $page->where('tab', 'password')->where('auth.user.has_password', false));
});

test('changing the password is read-only during maintenance', function () {
    app(SettingsRepository::class)->update('maintenance', ['enabled' => true, 'message' => 'Back soon.']);
    $user = User::factory()->create();

    $this->actingAs($user)->putJson(route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertStatus(423);

    expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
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
