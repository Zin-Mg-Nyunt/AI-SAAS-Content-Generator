<?php

use App\Domain\Identity\Enums\UserStatus;
use App\Models\User;

test('the settings page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('settings.edit'));

    $response->assertOk();
});

test('profile name can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), ['name' => 'Test User']);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/settings?tab=profile');

    expect($user->refresh()->name)->toBe('Test User');
});

test('the profile form cannot change the email', function () {
    $user = User::factory()->create(['email' => 'old@example.com']);

    $this
        ->actingAs($user)
        ->patch(route('profile.update'), ['name' => 'Test User', 'email' => 'new@example.com'])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->email)->toBe('old@example.com')
        ->and($user->email_verified_at)->not->toBeNull();
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/settings?tab=profile');

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('user can delete their account, which leaves a tombstone', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete(route('profile.destroy'), [
            'password' => 'password',
            'confirmation' => 'DELETE',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect($user->fresh())
        ->status->toBe(UserStatus::Deleted)
        ->email->toBeNull()
        ->deleted_at->not->toBeNull();
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from('/settings?tab=delete-account')
        ->delete(route('profile.destroy'), [
            'password' => 'wrong-password',
            'confirmation' => 'DELETE',
        ]);

    $response
        ->assertSessionHasErrors('password')
        ->assertRedirect('/settings?tab=delete-account');

    expect($user->fresh())->not->toBeNull();
});
