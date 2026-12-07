<?php

use App\Domain\Identity\Enums\LoginEventType;
use App\Domain\Identity\Models\LoginEvent;
use App\Domain\Identity\Models\SocialAccount;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

test('a Google account can be linked to only one user', function () {
    SocialAccount::factory()->create(['provider_user_id' => '1234567890']);

    expect(fn () => SocialAccount::factory()->create(['provider_user_id' => '1234567890']))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('a user can link a social account through the relation', function () {
    $user = User::factory()->create();

    $user->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => '42', 'email' => 'g@example.com']);

    expect($user->socialAccounts)->toHaveCount(1)
        ->and($user->socialAccounts->first()->user->is($user))->toBeTrue();
});

test('login events are cast to their type and carry only a creation time', function () {
    $user = User::factory()->create();

    $event = $user->loginEvents()->create(['type' => LoginEventType::Google, 'ip' => '203.0.113.9', 'user_agent' => 'Test']);

    expect($event->fresh()->type)->toBe(LoginEventType::Google)
        ->and($event->fresh()->created_at)->not->toBeNull()
        ->and($event->getAttributes())->not->toHaveKey('updated_at');
});

test('a login event stores a failed attempt with the factory state', function () {
    $event = LoginEvent::factory()->failed()->create();

    expect($event->type)->toBe(LoginEventType::Failed);
});

test('deleting a user row removes their social accounts and login events', function () {
    $user = User::factory()->create();
    SocialAccount::factory()->for($user)->create();
    LoginEvent::factory()->for($user)->create();

    $user->delete();

    expect(SocialAccount::query()->count())->toBe(0)
        ->and(LoginEvent::query()->count())->toBe(0);
});
