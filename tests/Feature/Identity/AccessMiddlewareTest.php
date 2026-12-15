<?php

use App\Domain\Identity\TwoFactorGate;
use App\Models\User;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::middleware(['web', 'auth', 'role:superadmin'])->get('/_test/superadmin', fn () => 'ok');
    Route::middleware(['web', 'auth'])->get('/_test/members', fn () => 'ok');
});

describe('suspension on every request', function () {
    test('a user suspended during a session is logged out and sent to login with the message', function () {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/_test/members')->assertOk();

        $user->forceFill(['suspended_permanently' => true])->save();

        $this->get('/_test/members')
            ->assertRedirect('/auth?mode=login')
            ->assertSessionHasErrors(['email' => 'Account suspended.'])
            ->assertSessionHas('auth_notice.kind', 'suspended');
        $this->assertGuest();
    });

    test('a JSON request from a suspended user gets 403 with the message', function () {
        $user = User::factory()->suspended()->create();

        $this->actingAs($user)->getJson('/_test/members')
            ->assertForbidden()
            ->assertJson(['message' => 'Account suspended.']);
    });

    test('an elapsed suspension does not block the request', function () {
        $user = User::factory()->create(['suspended_until' => now()->subMinute()]);

        $this->actingAs($user)->get('/_test/members')->assertOk();
    });
});

describe('role:superadmin', function () {
    test('lets a superadmin in', function () {
        $admin = User::factory()->superAdmin()->withTwoFactor()->create();

        $this->actingAs($admin)
            ->withSession([TwoFactorGate::SESSION_KEY => $admin->id])
            ->get('/_test/superadmin')
            ->assertOk();
    });

    test('returns 403 for an ordinary user', function () {
        $this->actingAs(User::factory()->create())->get('/_test/superadmin')->assertForbidden();
    });

    test('sends a guest to login', function () {
        $this->get('/_test/superadmin')->assertRedirect(route('login'));
    });
});

test('an unverified user can open the dashboard', function () {
    $this->actingAs(User::factory()->unverified()->create())
        ->get(route('dashboard'))
        ->assertOk();
});

test('the verified middleware refuses an unverified user', function () {
    Route::middleware(['web', 'auth', 'verified'])->get('/_test/verified', fn () => 'ok');

    $this->actingAs(User::factory()->unverified()->create())
        ->get('/_test/verified')
        ->assertRedirect(route('verification.notice'));
});
