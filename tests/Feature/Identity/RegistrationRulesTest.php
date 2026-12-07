<?php

use App\Domain\Admin\SettingsRepository;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

function registrationInput(array $overrides = []): array
{
    return [
        'name' => 'New Person',
        'email' => 'new@example.com',
        'password' => 'long-enough-password',
        'password_confirmation' => 'long-enough-password',
        'terms' => true,
        ...$overrides,
    ];
}

test('registering creates an unverified user with a lower-case email and logs them in', function () {
    $this->post(route('register.store'), registrationInput(['email' => '  New@Example.COM ']))
        ->assertRedirect(route('dashboard', absolute: false));

    $user = User::query()->where('email', 'new@example.com')->firstOrFail();

    expect($user->hasVerifiedEmail())->toBeFalse()
        ->and($user->isSuperAdmin())->toBeFalse();
    $this->assertAuthenticatedAs($user);
});

test('registration is refused with 403 while it is switched off', function () {
    app(SettingsRepository::class)->update('registration', ['enabled' => false]);

    $this->post(route('register.store'), registrationInput())->assertForbidden();

    expect(User::query()->count())->toBe(0);
});

test('registration is refused with 403 during maintenance', function () {
    app(SettingsRepository::class)->update('maintenance', ['enabled' => true]);

    $this->post(route('register.store'), registrationInput())->assertForbidden();

    expect(User::query()->count())->toBe(0);
});

test('registration needs the terms checkbox', function () {
    $this->post(route('register.store'), registrationInput(['terms' => false]))
        ->assertSessionHasErrors('terms');

    expect(User::query()->count())->toBe(0);
});

test('a password shorter than 8 characters is rejected', function () {
    $this->post(route('register.store'), registrationInput(['password' => 'short', 'password_confirmation' => 'short']))
        ->assertSessionHasErrors('password');
});

test('a fourth registration from one IP within an hour returns 429', function () {
    foreach (range(1, 3) as $i) {
        $this->post(route('register.store'), registrationInput(['email' => "person{$i}@example.com"]));
        auth()->logout();
    }

    $this->post(route('register.store'), registrationInput(['email' => 'person4@example.com']))
        ->assertStatus(429);

    expect(User::query()->count())->toBe(3);

    RateLimiter::clear('register');
});
