<?php

use App\Domain\Admin\SettingsRepository;
use App\Models\User;
use App\Notifications\QueuedVerifyEmail;
use App\Notifications\ResetPasswordNotification as ResetPassword;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

test('registering sends the verification email through the queue', function () {
    Notification::fake();

    $this->post(route('register.store'), [
        'name' => 'New', 'email' => 'new@example.com', 'password' => 'long-enough-password',
        'password_confirmation' => 'long-enough-password', 'terms' => true,
    ]);

    Notification::assertSentTo(User::query()->firstOrFail(), QueuedVerifyEmail::class);
    expect(new QueuedVerifyEmail)->toBeInstanceOf(ShouldQueue::class);
});

test('the verification link lasts 60 minutes', function () {
    $user = User::factory()->unverified()->create();

    $url = (new QueuedVerifyEmail)->toMail($user)->actionUrl;
    parse_str(parse_url($url, PHP_URL_QUERY), $query);

    expect((int) $query['expires'])->toBeBetween(now()->addMinutes(59)->timestamp, now()->addMinutes(60)->addSecond()->timestamp);
});

test('a valid link verifies the email and fires Verified once', function () {
    Event::fake([Verified::class]);
    $user = User::factory()->unverified()->create();
    $link = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $user->id, 'hash' => sha1($user->email)]);

    $this->actingAs($user)->get($link)->assertRedirect();

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    Event::assertDispatchedTimes(Verified::class, 1);
});

test('an expired link opens the link-expired mode and does not verify', function () {
    $user = User::factory()->unverified()->create();
    $link = URL::temporarySignedRoute('verification.verify', now()->subMinute(), ['id' => $user->id, 'hash' => sha1($user->email)]);

    $this->actingAs($user)->get($link)->assertRedirect('/auth?mode=verification-expired');

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('a second resend within a minute returns 429', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->post(route('verification.send'))->assertRedirect();
    $this->actingAs($user)->post(route('verification.send'))->assertStatus(429);

    Notification::assertSentToTimes($user, QueuedVerifyEmail::class, 1);
});

test('a seventh resend within an hour returns 429', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    foreach (range(1, 6) as $i) {
        $this->travel($i * 2)->minutes();
        $this->actingAs($user)->post(route('verification.send'))->assertRedirect();
    }

    $this->travel(2)->minutes();
    $this->actingAs($user)->post(route('verification.send'))->assertStatus(429);
});

describe('password reset', function () {
    function resetLinkFor(User $user): string
    {
        Notification::fake();
        test()->post(route('password.email'), ['email' => $user->email]);

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        return $token;
    }

    test('verifies an unverified email, fires Verified and ends every session', function () {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->create();
        DB::table('sessions')->insert([
            ['id' => 'mine-1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 'mine-2', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 'theirs', 'user_id' => $other->id, 'payload' => '', 'last_activity' => time()],
        ]);
        $token = resetLinkFor($user);
        Event::fake([Verified::class]);

        $this->post(route('password.update'), [
            'token' => $token, 'email' => $user->email,
            'password' => 'brand-new-password', 'password_confirmation' => 'brand-new-password',
        ])->assertSessionHasNoErrors();

        expect($user->fresh()->hasVerifiedEmail())->toBeTrue()
            ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
            ->and(DB::table('sessions')->where('user_id', $other->id)->count())->toBe(1);
        Event::assertDispatchedTimes(Verified::class, 1);
    });

    test('does not fire Verified again for an already verified email', function () {
        $user = User::factory()->create();
        $token = resetLinkFor($user);
        Event::fake([Verified::class]);

        $this->post(route('password.update'), [
            'token' => $token, 'email' => $user->email,
            'password' => 'brand-new-password', 'password_confirmation' => 'brand-new-password',
        ]);

        Event::assertNotDispatched(Verified::class);
    });

    test('the forgot-password answer is the same for an unknown email', function () {
        $known = User::factory()->create();

        $a = $this->post(route('password.email'), ['email' => $known->email]);
        $b = $this->post(route('password.email'), ['email' => 'nobody@example.com']);

        $a->assertSessionHas('status', "If an account exists, we've sent a link.");
        $b->assertSessionHas('status', "If an account exists, we've sent a link.");
        $b->assertSessionHasNoErrors();
    });

    test('a fourth request for one email within an hour returns 429', function () {
        foreach (range(1, 3) as $i) {
            $this->post(route('password.email'), ['email' => 'someone@example.com'])->assertSessionHasNoErrors();
        }

        $this->post(route('password.email'), ['email' => 'someone@example.com'])->assertStatus(429);
    });

    test('a reset in maintenance mode still works', function () {
        app(SettingsRepository::class)->update('maintenance', ['enabled' => true]);
        $user = User::factory()->create();
        $token = resetLinkFor($user);

        $this->post(route('password.update'), [
            'token' => $token, 'email' => $user->email,
            'password' => 'brand-new-password', 'password_confirmation' => 'brand-new-password',
        ])->assertSessionHasNoErrors();
    });
});

test('a verification link still works during maintenance', function () {
    app(SettingsRepository::class)->update('maintenance', ['enabled' => true, 'message' => 'Back soon.']);
    $user = User::factory()->unverified()->create();
    $link = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $user->id, 'hash' => sha1($user->email)]);

    $this->actingAs($user)->get($link)->assertRedirect();

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});
