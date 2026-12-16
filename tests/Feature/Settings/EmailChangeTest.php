<?php

use App\Domain\Billing\BonusEmailHasher;
use App\Domain\Billing\Models\BonusEmailHash;
use App\Domain\Identity\Actions\VerifyEmailAddress;
use App\Domain\Identity\Models\EmailChangeRequest;
use App\Domain\Identity\Models\SocialAccount;
use App\Models\User;
use App\Notifications\EmailChangedNotice;
use App\Notifications\VerifyNewEmail;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

function confirmed(): array
{
    return ['auth.password_confirmed_at' => time()];
}

/** Requests a change and returns the plain token the email carries. */
function requestChange(User $user, string $newEmail, $test): string
{
    Notification::fake();

    $test->actingAs($user)->withSession(confirmed())->post(route('email-change.store'), ['new_email' => $newEmail])
        ->assertSessionHasNoErrors();

    $token = null;
    Notification::assertSentOnDemand(VerifyNewEmail::class, function (VerifyNewEmail $notification, array $channels, object $notifiable) use (&$token) {
        $token = basename(parse_url($notification->toMail($notifiable)->actionUrl, PHP_URL_PATH));

        return true;
    });

    return $token;
}

beforeEach(function () {
    RateLimiter::clear('email-change');
});

/** Opens the next request in a browser that is not signed in, as the email link usually is. */
function asGuest($test): void
{
    app('auth')->forgetGuards();
    $test->flushSession();
}

test('a request needs a recent password confirmation', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('email-change.store'), ['new_email' => 'new@example.com'])
        ->assertRedirect(route('password.confirm'));

    expect(EmailChangeRequest::count())->toBe(0);
});

test('a request keeps the old email, stores only a hash and mails the new address', function () {
    $user = User::factory()->create(['email' => 'old@example.com']);

    $token = requestChange($user, 'New@Example.com', $this);
    $pending = EmailChangeRequest::sole();

    expect($user->refresh()->email)->toBe('old@example.com')
        ->and($pending->new_email)->toBe('new@example.com')
        ->and($pending->token_hash)->toBe(hash('sha256', $token))
        ->and($pending->token_hash)->not->toBe($token)
        ->and(strlen($token))->toBe(64)
        ->and($pending->expires_at->between(now()->addMinutes(59), now()->addMinutes(60)->addSeconds(5)))->toBeTrue();
    Notification::assertSentOnDemand(VerifyNewEmail::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'new@example.com');
});

test('a request is refused for the current email, a bad email, a used email or an email in another open request', function () {
    $user = User::factory()->create(['email' => 'me@example.com']);
    User::factory()->create(['email' => 'taken@example.com']);
    $other = User::factory()->create();
    $other->emailChangeRequest()->create(['new_email' => 'claimed@example.com', 'token_hash' => str_repeat('a', 64), 'expires_at' => now()->addMinutes(30)]);

    foreach (['ME@example.com', 'not-an-email', 'Taken@Example.com', 'claimed@example.com'] as $email) {
        $this->actingAs($user)->withSession(confirmed())->post(route('email-change.store'), ['new_email' => $email])
            ->assertSessionHasErrors('new_email');
    }

    expect(EmailChangeRequest::where('user_id', $user->id)->count())->toBe(0);
});

test('an expired request for an address no longer blocks it', function () {
    $other = User::factory()->create();
    $other->emailChangeRequest()->create(['new_email' => 'free@example.com', 'token_hash' => str_repeat('a', 64), 'expires_at' => now()->subMinute()]);
    $user = User::factory()->create();

    requestChange($user, 'free@example.com', $this);

    expect(EmailChangeRequest::sole()->user_id)->toBe($user->id);
});

test('a new request replaces the old one, and the old link stops working', function () {
    $user = User::factory()->create();
    $firstToken = requestChange($user, 'first@example.com', $this);
    requestChange($user, 'second@example.com', $this);

    expect(EmailChangeRequest::sole()->new_email)->toBe('second@example.com');

    asGuest($this);
    $this->post(route('email-change.apply', $firstToken))->assertRedirect(route('login'));
    expect($user->refresh()->email)->not->toBe('first@example.com');
});

test('resend issues a fresh link and invalidates the old one', function () {
    $user = User::factory()->create();
    $oldToken = requestChange($user, 'new@example.com', $this);
    Notification::fake();

    $this->actingAs($user)->post(route('email-change.resend'))->assertSessionHasNoErrors();

    Notification::assertSentOnDemandTimes(VerifyNewEmail::class, 1);
    expect(EmailChangeRequest::sole()->token_hash)->not->toBe(hash('sha256', $oldToken));
});

test('resend is limited to 1 per minute', function () {
    $user = User::factory()->create();
    requestChange($user, 'new@example.com', $this);
    RateLimiter::clear('email-change-resend');
    Notification::fake();

    $this->actingAs($user)->post(route('email-change.resend'))->assertSessionHasNoErrors();
    $this->actingAs($user)->post(route('email-change.resend'))->assertTooManyRequests();
});

test('resend without a pending change is an error', function () {
    $this->actingAs(User::factory()->create())->post(route('email-change.resend'))->assertSessionHasErrors('new_email');
});

test('a pending change can be cancelled', function () {
    $user = User::factory()->create();
    requestChange($user, 'new@example.com', $this);

    $this->actingAs($user)->delete(route('email-change.destroy'))->assertSessionHasNoErrors();

    expect(EmailChangeRequest::count())->toBe(0);
});

test('the settings page shows the pending change until it expires', function () {
    $user = User::factory()->create();
    requestChange($user, 'new@example.com', $this);

    $this->actingAs($user)->get(route('settings.edit', ['tab' => 'email']))
        ->assertInertia(fn ($page) => $page->where('pendingEmailChange.email', 'new@example.com'));

    $this->travel(61)->minutes();

    $this->actingAs($user)->get(route('settings.edit', ['tab' => 'email']))
        ->assertInertia(fn ($page) => $page->where('pendingEmailChange', null));
});

test('confirming swaps the email, ends other sessions, rotates the remember token and warns the old address', function () {
    $user = User::factory()->create(['email' => 'old@example.com', 'remember_token' => 'old-remember']);
    $token = requestChange($user, 'new@example.com', $this);
    DB::table('sessions')->insert(['id' => 'elsewhere', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    $creditsBefore = $user->wallet->balance;
    $hashesBefore = BonusEmailHash::count();
    Notification::fake();
    asGuest($this);

    $this->post(route('email-change.apply', $token))->assertRedirect(route('login'));

    $user->refresh();
    expect($user->email)->toBe('new@example.com')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->remember_token)->not->toBe('old-remember')
        ->and(EmailChangeRequest::count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and($user->wallet->refresh()->balance)->toBe($creditsBefore)
        ->and(BonusEmailHash::count())->toBe($hashesBefore);
    Notification::assertSentOnDemand(EmailChangedNotice::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'old@example.com');
});

test('confirming while signed in keeps this browser and goes to Settings', function () {
    $user = User::factory()->create();
    $token = requestChange($user, 'new@example.com', $this);

    $this->actingAs($user)->post(route('email-change.apply', $token))->assertRedirect('/settings?tab=email');

    $this->assertAuthenticatedAs($user);
});

test('an unverified user who confirms is verified and gets the signup bonus for the new email once', function () {
    $user = User::factory()->unverified()->create(['email' => 'typo@example.com']);
    $token = requestChange($user, 'right@example.com', $this);

    $this->post(route('email-change.apply', $token))->assertRedirect();

    $user->refresh();
    expect($user->email_verified_at)->not->toBeNull()
        ->and($user->signup_bonus_granted_at)->not->toBeNull()
        ->and($user->wallet->refresh()->balance)->toBe(20)
        ->and(BonusEmailHash::count())->toBe(1);
});

test('an unverified user whose new email already received a bonus gets none', function () {
    $hash = app(BonusEmailHasher::class)->hash('used@example.com');
    BonusEmailHash::create(['email_hash' => $hash]);
    $user = User::factory()->unverified()->create();
    $token = requestChange($user, 'used@example.com', $this);

    $this->post(route('email-change.apply', $token));

    $user->refresh();
    expect($user->email)->toBe('used@example.com')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->wallet->refresh()->balance)->toBe(0)
        ->and($user->signup_bonus_eligible)->toBeFalse();
});

test('the old email can no longer receive a second bonus after the change', function () {
    $user = User::factory()->unverified()->create(['email' => 'first@example.com']);
    $this->actingAs($user);
    $verify = app(VerifyEmailAddress::class);
    $verify->handle($user);
    $token = requestChange($user->refresh(), 'second@example.com', $this);
    $this->post(route('email-change.apply', $token));

    $newcomer = User::factory()->unverified()->create(['email' => 'first@example.com']);
    $verify->handle($newcomer);

    expect($newcomer->wallet->refresh()->balance)->toBe(0)
        ->and($user->refresh()->wallet->balance)->toBe(20);
});

test('a link works once only', function () {
    $user = User::factory()->create(['email' => 'old@example.com']);
    $token = requestChange($user, 'new@example.com', $this);
    asGuest($this);

    $this->post(route('email-change.apply', $token))->assertInertiaFlash('toast.type', 'success');
    $user->refresh()->forceFill(['email' => 'changed-again@example.com'])->save();
    asGuest($this);
    $this->post(route('email-change.apply', $token))->assertInertiaFlash('toast.type', 'error');

    expect($user->refresh()->email)->toBe('changed-again@example.com');
});

test('an unknown or expired link changes nothing', function () {
    $user = User::factory()->create(['email' => 'old@example.com']);
    $token = requestChange($user, 'new@example.com', $this);

    $this->post(route('email-change.apply', str_repeat('x', 64)));
    $this->travel(61)->minutes();
    $this->post(route('email-change.apply', $token));

    expect($user->refresh()->email)->toBe('old@example.com');
});

test('if the address was taken in the meantime the change is refused and the request removed', function () {
    $user = User::factory()->create(['email' => 'old@example.com']);
    $token = requestChange($user, 'contested@example.com', $this);
    User::factory()->create(['email' => 'contested@example.com']);

    $this->post(route('email-change.apply', $token));

    expect($user->refresh()->email)->toBe('old@example.com')
        ->and(EmailChangeRequest::count())->toBe(0);
});

test('a suspended account cannot complete a change', function () {
    $user = User::factory()->create(['email' => 'old@example.com']);
    $token = requestChange($user, 'new@example.com', $this);
    $user->forceFill(['suspended_permanently' => true])->save();

    $this->post(route('email-change.apply', $token));

    expect($user->refresh()->email)->toBe('old@example.com');
});

test('the confirm page and button share the limit of 10 per minute per IP', function () {
    RateLimiter::clear('email-change-confirm');

    foreach (range(1, 5) as $ignored) {
        $this->get(route('email-change.confirm', str_repeat('x', 64)))->assertOk();
        $this->post(route('email-change.apply', str_repeat('x', 64)))->assertRedirect();
    }

    $this->get(route('email-change.confirm', str_repeat('x', 64)))->assertTooManyRequests();
    $this->post(route('email-change.apply', str_repeat('x', 64)))->assertTooManyRequests();
});

test('a Google-only user must sign in with Google again before requesting a change', function () {
    $user = User::factory()->create(['password' => null]);
    SocialAccount::factory()->for($user)->create(['provider' => 'google', 'provider_user_id' => 'g-1']);

    $this->actingAs($user)->post(route('email-change.store'), ['new_email' => 'new@example.com'])
        ->assertSessionHasErrors('reauthenticate');
    expect(EmailChangeRequest::count())->toBe(0);

    Notification::fake();
    $this->actingAs($user)
        ->withSession(['google_reauth' => ['user_id' => $user->id, 'provider_user_id' => 'g-1', 'confirmed_at' => time()]])
        ->post(route('email-change.store'), ['new_email' => 'new@example.com'])
        ->assertSessionHasNoErrors();

    expect(EmailChangeRequest::count())->toBe(1);
});

test('the notice masks the new address', function () {
    expect(EmailChangedNotice::mask('jane.doe@example.com'))->toBe('j***@example.com');
});

test('opening the link shows a confirmation page and changes nothing', function () {
    $user = User::factory()->create(['email' => 'old@example.com', 'remember_token' => 'old-remember']);
    $token = requestChange($user, 'new@example.com', $this);
    DB::table('sessions')->insert(['id' => 'elsewhere', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    $pending = EmailChangeRequest::sole();
    Notification::fake();
    asGuest($this);

    $response = $this->get(route('email-change.confirm', $token));

    $response->assertOk()->assertInertia(fn ($page) => $page
        ->component('auth/ConfirmEmailChange')
        ->where('valid', true)
        ->where('newEmail', 'new@example.com')
        ->has('expiresAt')
        ->missing('token'));
    expect(json_encode($response->viewData('page')['props']))->not->toContain($token)
        ->and($user->refresh()->email)->toBe('old@example.com')
        ->and($user->remember_token)->toBe('old-remember')
        ->and(EmailChangeRequest::sole()->token_hash)->toBe($pending->token_hash)
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(1);
    Notification::assertNothingSent();
});

test('a scanner that opens the link again and again cannot confirm it, and the person still can', function () {
    $user = User::factory()->create(['email' => 'old@example.com']);
    $token = requestChange($user, 'new@example.com', $this);
    asGuest($this);

    foreach (range(1, 3) as $ignored) {
        $this->get(route('email-change.confirm', $token))->assertOk();
        $this->head(route('email-change.confirm', $token));
    }

    expect($user->refresh()->email)->toBe('old@example.com')
        ->and(EmailChangeRequest::count())->toBe(1);

    $this->post(route('email-change.apply', $token));

    expect($user->refresh()->email)->toBe('new@example.com');
});

test('the confirmation page is not cached and sends no referrer', function () {
    $user = User::factory()->create();
    $token = requestChange($user, 'new@example.com', $this);

    $this->get(route('email-change.confirm', $token))
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('Cache-Control', 'no-store, private');
});

test('the page refuses an unknown, expired, used or unavailable link without a Confirm option', function (Closure $arrange, string $message) {
    $user = User::factory()->create(['email' => 'old@example.com']);
    $token = requestChange($user, 'new@example.com', $this);
    $token = $arrange($user, $token, $this);
    asGuest($this);

    $this->get(route('email-change.confirm', $token))->assertOk()->assertInertia(fn ($page) => $page
        ->where('valid', false)
        ->where('message', fn (string $text) => str_contains($text, $message))
        ->missing('newEmail'));

    expect($user->refresh()->email)->toBe('old@example.com');
})->with([
    'unknown' => [fn () => str_repeat('x', 64), 'not valid'],
    'expired' => [function ($user, $token, $test) {
        $test->travel(61)->minutes();

        return $token;
    }, 'expired'],
    'already used' => [function ($user, $token) {
        EmailChangeRequest::query()->delete();

        return $token;
    }, 'not valid'],
    'suspended' => [function ($user, $token) {
        $user->forceFill(['suspended_permanently' => true])->save();

        return $token;
    }, 'can’t change'],
    'address taken' => [function ($user, $token) {
        User::factory()->create(['email' => 'new@example.com']);

        return $token;
    }, 'another account'],
]);

test('the page does not remove a request whose address was taken; only the POST does', function () {
    $user = User::factory()->create(['email' => 'old@example.com']);
    $token = requestChange($user, 'new@example.com', $this);
    User::factory()->create(['email' => 'new@example.com']);
    asGuest($this);

    $this->get(route('email-change.confirm', $token));
    expect(EmailChangeRequest::count())->toBe(1);

    $this->post(route('email-change.apply', $token))->assertInertiaFlash('toast.type', 'error');
    expect(EmailChangeRequest::count())->toBe(0);
});

test('the confirm button is protected against CSRF', function () {
    $user = User::factory()->create(['email' => 'old@example.com']);
    $token = requestChange($user, 'new@example.com', $this);
    asGuest($this);

    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });

    $this->post(route('email-change.apply', $token))->assertStatus(419);

    expect($user->refresh()->email)->toBe('old@example.com')
        ->and(EmailChangeRequest::count())->toBe(1);
});

test('the confirm routes stay open to guests and never need the maintenance-blocked middleware', function () {
    $routes = collect(['email-change.confirm', 'email-change.apply'])
        ->map(fn (string $name) => app('router')->getRoutes()->getByName($name));

    foreach ($routes as $route) {
        expect($route->gatherMiddleware())->not->toContain('auth')
            ->and($route->gatherMiddleware())->toContain('throttle:email-change-confirm');
    }
});
