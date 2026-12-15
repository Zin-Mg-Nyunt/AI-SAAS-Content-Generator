<?php

use App\Domain\Admin\Models\AdminActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

function superAdminWithTwoFactor(): User
{
    return User::factory()->superAdmin()->withTwoFactor()->create();
}

test('removes the 2FA secret, recovery codes and confirmation', function () {
    $admin = superAdminWithTwoFactor();

    $this->artisan('app:reset-admin-2fa', ['email' => $admin->email, '--force' => true])->assertSuccessful();

    $admin->refresh();
    expect(AdminActivityLog::query()->sole())
        ->admin_id->toBeNull()
        ->action->toBe('admin.two_factor_reset')
        ->target_id->toBe($admin->id);
    expect($admin->two_factor_secret)->toBeNull()
        ->and($admin->two_factor_recovery_codes)->toBeNull()
        ->and($admin->two_factor_confirmed_at)->toBeNull();
});

test('ends every session of that superadmin only', function () {
    $admin = superAdminWithTwoFactor();
    $other = User::factory()->create();
    DB::table('sessions')->insert([
        ['id' => 'a', 'user_id' => $admin->id, 'payload' => '', 'last_activity' => time()],
        ['id' => 'b', 'user_id' => $other->id, 'payload' => '', 'last_activity' => time()],
    ]);

    $this->artisan('app:reset-admin-2fa', ['email' => $admin->email, '--force' => true])->assertSuccessful();

    expect(DB::table('sessions')->pluck('user_id')->all())->toBe([$other->id]);
});

test('writes a log line without the email or any secret', function () {
    Log::spy();
    $admin = superAdminWithTwoFactor();

    $this->artisan('app:reset-admin-2fa', ['email' => $admin->email, '--force' => true]);

    Log::shouldHaveReceived('warning')->once()->with(Mockery::type('string'), ['user_id' => $admin->id]);
});

test('asks for confirmation and changes nothing on no', function () {
    $admin = superAdminWithTwoFactor();

    $this->artisan('app:reset-admin-2fa', ['email' => $admin->email])
        ->expectsConfirmation("Reset two-factor authentication for {$admin->email}? All their sessions end.", 'no')
        ->assertFailed();

    expect($admin->fresh()->two_factor_confirmed_at)->not->toBeNull();
});

test('refuses an ordinary user and an unknown email', function () {
    $user = User::factory()->withTwoFactor()->create();

    $this->artisan('app:reset-admin-2fa', ['email' => $user->email, '--force' => true])
        ->expectsOutputToContain('not a superadmin')
        ->assertFailed();
    expect($user->fresh()->two_factor_confirmed_at)->not->toBeNull();

    $this->artisan('app:reset-admin-2fa', ['email' => 'nobody@example.com', '--force' => true])
        ->expectsOutputToContain('No account')
        ->assertFailed();
});

test('the superadmin logs in with the password only after a reset', function () {
    $admin = superAdminWithTwoFactor();
    $this->artisan('app:reset-admin-2fa', ['email' => $admin->email, '--force' => true]);

    $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password']);

    $this->assertAuthenticatedAs($admin);
    $this->get(route('dashboard'))->assertOk();
});
