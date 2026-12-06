<?php

use App\Domain\Identity\Enums\UserRole;
use App\Domain\Identity\Enums\UserStatus;
use App\Models\User;

test('a new user is an active ordinary user', function () {
    $user = User::factory()->create();

    foreach ([$user, $user->fresh()] as $model) {
        expect($model->role)->toBe(UserRole::User)
            ->and($model->status)->toBe(UserStatus::Active)
            ->and($model->theme)->toBe('system')
            ->and($model->signup_bonus_eligible)->toBeTrue()
            ->and($model->isAdmin())->toBeFalse()
            ->and($model->isSuspended())->toBeFalse();
    }
});

test('role and account state cannot be mass assigned', function () {
    $user = new User;
    $user->fill([
        'name' => 'A', 'role' => 'admin', 'status' => 'deleted',
        'suspended_permanently' => true, 'signup_bonus_eligible' => false,
    ]);

    expect($user->role)->toBe(UserRole::User)
        ->and($user->status)->toBe(UserStatus::Active)
        ->and($user->suspended_permanently)->toBeFalse()
        ->and($user->signup_bonus_eligible)->toBeTrue();
});

test('only a permanent or still running suspension counts', function () {
    expect(User::factory()->suspended()->make()->isSuspended())->toBeTrue()
        ->and(User::factory()->make()->forceFill(['suspended_until' => now()->addDay()])->isSuspended())->toBeTrue()
        ->and(User::factory()->make()->forceFill(['suspended_until' => now()->subMinute()])->isSuspended())->toBeFalse();
});

test('a user can exist without a password', function () {
    expect(User::factory()->create(['password' => null])->fresh()->password)->toBeNull();
});

test('the admin factory state creates an admin', function () {
    expect(User::factory()->admin()->create()->isAdmin())->toBeTrue();
});

test('internal account fields are not serialised', function () {
    expect(User::factory()->create()->toArray())
        ->not->toHaveKeys(['password', 'signup_bonus_eligible', 'signup_bonus_granted_at', 'deleted_at']);
});
