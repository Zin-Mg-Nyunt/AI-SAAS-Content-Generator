<?php

use App\Actions\Fortify\ResetUserPassword;
use App\Domain\Admin\SettingsRepository;
use App\Domain\Billing\Enums\CreditTransactionType;
use App\Domain\Billing\Enums\SignupBonusOutcome;
use App\Domain\Billing\Models\BonusEmailHash;
use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Identity\Actions\ConfirmEmailChange;
use App\Domain\Identity\Actions\CreateGoogleUser;
use App\Domain\Identity\Actions\DeleteAccount;
use App\Domain\Identity\Actions\RequestEmailChange;
use App\Domain\Identity\Actions\VerifyEmailAddress;
use App\Models\User;
use App\Notifications\VerifyNewEmail;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;

function verifyLink(User $user): string
{
    return URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $user->id, 'hash' => sha1($user->email)]);
}

function bonusBalance(User $user): int
{
    return $user->wallet()->value('balance');
}

describe('verify link', function () {
    test('verifies the email and adds the bonus in one go', function () {
        $user = User::factory()->unverified()->create(['email' => 'new@example.com']);

        $this->actingAs($user)->get(verifyLink($user))
            ->assertRedirect('/dashboard?verified=1')
            ->assertInertiaFlash('verification', 'bonus-granted')
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Email verified. 20 credits added']);

        $user->refresh();
        $row = CreditTransaction::query()->sole();

        expect($user->hasVerifiedEmail())->toBeTrue()
            ->and($user->signup_bonus_granted_at)->not->toBeNull()
            ->and(bonusBalance($user))->toBe(20)
            ->and($row->type)->toBe(CreditTransactionType::SignupBonus)
            ->and(BonusEmailHash::query()->sole()->email_hash)->toBe(hash_hmac('sha256', 'new@example.com', 'test-email-hash-key'));
    });

    test('clicking the link again adds nothing', function () {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get(verifyLink($user));
        $this->actingAs($user)->get(verifyLink($user))->assertRedirect('/dashboard?verified=1');

        expect(bonusBalance($user))->toBe(20)
            ->and(CreditTransaction::query()->count())->toBe(1);
    });

    test('an email that already had a bonus gets none, with its own message', function () {
        BonusEmailHash::query()->create(['email_hash' => hash_hmac('sha256', 'again@example.com', 'test-email-hash-key')]);
        $user = User::factory()->unverified()->create(['email' => ' Again@Example.com ']);

        $this->actingAs($user)->get(verifyLink($user))
            ->assertInertiaFlash('verification', 'bonus-unavailable');

        $user->refresh();

        expect($user->hasVerifiedEmail())->toBeTrue()
            ->and($user->signup_bonus_eligible)->toBeFalse()
            ->and($user->signup_bonus_granted_at)->toBeNull()
            ->and(bonusBalance($user))->toBe(0)
            ->and(CreditTransaction::query()->count())->toBe(0);
    });

    test('fires Verified once', function () {
        Event::fake([Verified::class]);
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get(verifyLink($user));
        $this->actingAs($user)->get(verifyLink($user));

        Event::assertDispatchedTimes(Verified::class, 1);
    });
});

test('the bonus amount comes from the settings at the time of verification', function () {
    app(SettingsRepository::class)->update('credits', ['signup_bonus' => 35]);
    $user = User::factory()->unverified()->create();

    app(VerifyEmailAddress::class)->handle($user);

    expect(bonusBalance($user))->toBe(35);
});

test('a bonus setting of 0 grants nothing and keeps the email free', function () {
    app(SettingsRepository::class)->update('credits', ['signup_bonus' => 0]);
    $user = User::factory()->unverified()->create();

    $result = app(VerifyEmailAddress::class)->handle($user);

    expect($result->bonus)->toBe(SignupBonusOutcome::NotOffered)
        ->and($user->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and(BonusEmailHash::query()->count())->toBe(0)
        ->and(CreditTransaction::query()->count())->toBe(0);
});

test('a superadmin gets no bonus', function () {
    $admin = User::factory()->superAdmin()->unverified()->create();

    $result = app(VerifyEmailAddress::class)->handle($admin);

    expect($result->bonus)->toBe(SignupBonusOutcome::NotOffered)
        ->and(bonusBalance($admin))->toBe(0)
        ->and(BonusEmailHash::query()->count())->toBe(0);
});

test('a failure rolls back the verification and the hash', function () {
    config(['app.email_hash_key' => null]);
    $user = User::factory()->unverified()->create();

    expect(fn () => app(VerifyEmailAddress::class)->handle($user))->toThrow(RuntimeException::class, 'EMAIL_HASH_KEY');

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse()
        ->and(BonusEmailHash::query()->count())->toBe(0)
        ->and(bonusBalance($user))->toBe(0);
});

test('locks the user row before the wallet', function () {
    $user = User::factory()->unverified()->create();

    DB::enableQueryLog();
    app(VerifyEmailAddress::class)->handle($user);
    $locks = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql) => str_contains($sql, 'for update'))->values();
    DB::disableQueryLog();

    expect($locks[0])->toContain('from `users`')
        ->and($locks[1])->toContain('from `wallets`');
});

test('a password reset of an unverified account verifies it with the bonus', function () {
    $user = User::factory()->unverified()->create();

    app(ResetUserPassword::class)->reset($user, ['password' => 'a-new-long-password', 'password_confirmation' => 'a-new-long-password']);

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and(bonusBalance($user))->toBe(20);
});

test('a new Google account with a verified email gets the bonus', function () {
    $user = app(CreateGoogleUser::class)->handle('google-bonus-1', 'g@example.com', 'G', emailVerified: true);

    expect($user->hasVerifiedEmail())->toBeTrue()
        ->and(bonusBalance($user))->toBe(20);
});

test('a new Google account with an unverified email gets nothing yet', function () {
    $user = app(CreateGoogleUser::class)->handle('google-bonus-2', 'h@example.com', 'H', emailVerified: false);

    expect($user->hasVerifiedEmail())->toBeFalse()
        ->and(bonusBalance($user))->toBe(0);
});

test('the hash table has no column that links back to an account', function () {
    expect(Schema::getColumnListing('bonus_email_hashes'))->toEqualCanonicalizing(['email_hash', 'created_at']);
});

/** Registers with A, verifies, moves to B and deletes the account: A has had its bonus. */
function spendBonusOnFirstAccount(object $test): void
{
    Notification::fake();
    $test->post(route('register.store'), [
        'name' => 'First', 'email' => 'story@example.com', 'password' => 'long-enough-password',
        'password_confirmation' => 'long-enough-password', 'terms' => true,
    ])->assertRedirect();
    $user = User::query()->where('email', 'story@example.com')->sole();
    $test->get(verifyLink($user));
    expect(bonusBalance($user))->toBe(20);

    app(RequestEmailChange::class)->handle($user, 'moved@example.com');
    $token = null;
    Notification::assertSentOnDemand(VerifyNewEmail::class, function (VerifyNewEmail $notification, array $channels, object $notifiable) use (&$token) {
        $token = basename(parse_url($notification->toMail($notifiable)->actionUrl, PHP_URL_PATH));

        return true;
    });
    app(ConfirmEmailChange::class)->handle($token);
    expect($user->fresh()->email)->toBe('moved@example.com');

    app(DeleteAccount::class)->handle($user->fresh());
    auth()->logout();
}

describe('one bonus per email over the life of an address (F-Q1)', function () {
    test('registering again with the first email gets no bonus, by email or by Google, in any letter case', function (Closure $registerAgain) {
        spendBonusOnFirstAccount($this);

        $again = $registerAgain($this);

        expect($again->hasVerifiedEmail())->toBeTrue()
            ->and(bonusBalance($again))->toBe(0)
            ->and($again->signup_bonus_eligible)->toBeFalse()
            ->and(BonusEmailHash::query()->count())->toBe(1);
    })->with([
        'by email, other case' => [function (object $test) {
            $test->post(route('register.store'), [
                'name' => 'Again', 'email' => 'Story@Example.COM', 'password' => 'long-enough-password',
                'password_confirmation' => 'long-enough-password', 'terms' => true,
            ])->assertRedirect();
            $user = User::query()->where('email', 'story@example.com')->sole();
            $test->get(verifyLink($user));

            return $user->fresh();
        }],
        'by Google, other case' => [fn () => app(CreateGoogleUser::class)->handle('google-story', 'STORY@example.com', 'Again', emailVerified: true)],
    ]);

    test('an email that was never used still gets the bonus', function () {
        spendBonusOnFirstAccount($this);

        $fresh = app(CreateGoogleUser::class)->handle('google-fresh', 'fresh@example.com', 'Fresh', emailVerified: true);

        expect(bonusBalance($fresh))->toBe(20)
            ->and(BonusEmailHash::query()->count())->toBe(2);
    });
});
