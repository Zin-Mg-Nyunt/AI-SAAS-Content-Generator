<?php

use App\Domain\Identity\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('creates a verified superadmin with a hashed password and no 2FA yet', function () {
    $this->artisan('app:create-superadmin', ['--name' => 'Ada', '--email' => ' ADA@Example.com '])
        ->expectsQuestion('Password (at least 8 characters)', 'a-long-password')
        ->expectsQuestion('Confirm password', 'a-long-password')
        ->expectsOutputToContain('created')
        ->assertSuccessful();

    $user = User::query()->where('email', 'ada@example.com')->firstOrFail();

    expect($user->role)->toBe(UserRole::SuperAdmin)
        ->and($user->isSuperAdmin())->toBeTrue()
        ->and($user->name)->toBe('Ada')
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and(Hash::check('a-long-password', $user->password))->toBeTrue()
        ->and($user->two_factor_confirmed_at)->toBeNull();
});

test('asks for a missing name and email', function () {
    $this->artisan('app:create-superadmin')
        ->expectsQuestion('Name', 'Asked')
        ->expectsQuestion('Email address', 'ask@example.com')
        ->expectsQuestion('Password (at least 8 characters)', 'a-long-password')
        ->expectsQuestion('Confirm password', 'a-long-password')
        ->assertSuccessful();

    expect(User::query()->where('email', 'ask@example.com')->value('role'))->toBe(UserRole::SuperAdmin);
});

test('refuses bad input and creates nothing', function (string $email, string $password, string $confirmation, string $message) {
    $this->artisan('app:create-superadmin', ['--name' => 'Bad', '--email' => $email])
        ->expectsQuestion('Password (at least 8 characters)', $password)
        ->expectsQuestion('Confirm password', $confirmation)
        ->expectsOutputToContain($message)
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
})->with([
    'short password' => ['bad@example.com', 'short', 'short', 'at least 8'],
    'mismatch' => ['bad@example.com', 'a-long-password', 'another-one', 'confirmation'],
    'invalid email' => ['not-an-email', 'a-long-password', 'a-long-password', 'email'],
]);

test('never promotes or changes an existing account', function () {
    $user = User::factory()->create(['email' => 'user@example.com']);
    $hash = $user->password;

    $this->artisan('app:create-superadmin', ['--name' => 'Other', '--email' => 'user@example.com'])
        ->expectsQuestion('Password (at least 8 characters)', 'a-long-password')
        ->expectsQuestion('Confirm password', 'a-long-password')
        ->expectsOutputToContain('already been taken')
        ->assertFailed();

    expect($user->fresh()->role)->toBe(UserRole::User)
        ->and($user->fresh()->password)->toBe($hash)
        ->and(User::query()->count())->toBe(1);
});
