<?php

use App\Domain\Identity\Enums\LoginEventType;
use App\Domain\Identity\Models\LoginEvent;
use App\Models\User;

test('a user is sent to the dashboard after login', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));
});

test('a superadmin is sent to the admin area after login', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
        ->assertRedirect('/admin');
});

test('the intended URL wins over the default redirect', function () {
    $user = User::factory()->create();

    $this->get(route('settings.edit'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('settings.edit', absolute: false));
});

test('the email is matched without regard to case', function () {
    $user = User::factory()->create(['email' => 'mixed@example.com']);

    $this->post(route('login.store'), ['email' => ' Mixed@Example.com ', 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

test('a permanently suspended user is refused with the suspension message', function () {
    $user = User::factory()->suspended()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => 'Account suspended.']);

    $this->assertGuest();
});

test('a temporarily suspended user is told until when', function () {
    $user = User::factory()->create(['suspended_until' => now()->addDays(3)]);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => 'Account suspended until '.now()->addDays(3)->format('j M Y').'.']);
});

test('a user whose suspension has ended can log in', function () {
    $user = User::factory()->create(['suspended_until' => now()->subMinute()]);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));
});

test('the suspension message is not shown for a wrong password', function () {
    $user = User::factory()->suspended()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors(['email' => trans('auth.failed')]);
});

test('a user gets a remember-me cookie and a superadmin does not', function (string $state, bool $expected) {
    $account = User::factory()->{$state}()->create();

    $response = $this->post(route('login.store'), ['email' => $account->email, 'password' => 'password', 'remember' => true]);

    $hasCookie = collect($response->headers->getCookies())
        ->contains(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_'));

    expect($hasCookie)->toBe($expected);
})->with([
    'user' => ['unverified', true],
    'superadmin' => ['superAdmin', false],
]);

test('a sixth login attempt within a minute returns 429', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $i) {
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password']);
    }

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertStatus(429);
});

describe('login events', function () {
    test('login, failed login and logout are recorded with IP and user agent', function () {
        $user = User::factory()->create();

        $this->withHeader('User-Agent', 'TestBrowser/1.0')
            ->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password']);
        $this->withHeader('User-Agent', 'TestBrowser/1.0')
            ->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->post(route('logout'));

        $events = $user->loginEvents()->orderBy('id')->get();

        expect($events->pluck('type')->all())->toBe([LoginEventType::Failed, LoginEventType::Login, LoginEventType::Logout])
            ->and($events[0]->user_agent)->toBe('TestBrowser/1.0')
            ->and($events[0]->ip)->toBe('127.0.0.1');
    });

    test('a failed login for an unknown email is not stored', function () {
        $this->post(route('login.store'), ['email' => 'nobody@example.com', 'password' => 'wrong-password']);

        expect(LoginEvent::query()->count())->toBe(0);
    });

    test('a refused suspended login is not recorded as a failed login', function () {
        $user = User::factory()->suspended()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        expect($user->loginEvents()->count())->toBe(0);
    });

    test('a Google login is recorded with its own type', function () {
        $user = User::factory()->create();

        request()->attributes->set('login_method', 'google');
        auth()->login($user);

        expect($user->loginEvents()->sole()->type)->toBe(LoginEventType::Google);
    });
});
