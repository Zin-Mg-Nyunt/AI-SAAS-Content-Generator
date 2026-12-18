<?php

use App\Domain\Admin\SettingsRepository;
use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\Enums\CreditTransactionType;
use App\Domain\Billing\Jobs\ExpireOpenCheckouts;
use App\Domain\Billing\Models\CreditReservation;
use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\StripeCheckout;
use App\Domain\Catalog\Models\CustomTone;
use App\Domain\Content\Models\Content;
use App\Domain\Generation\Models\Generation;
use App\Domain\Identity\Actions\DeleteAccount;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Exceptions\AccountDeletionException;
use App\Domain\Identity\Models\LoginEvent;
use App\Domain\Identity\Models\SocialAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Stripe\Exception\InvalidRequestException;

beforeEach(fn () => Queue::fake());

/** A queued generation holding one credit, as StartGeneration leaves it. */
function deletionHeldGeneration(User $user): Generation
{
    $generation = Generation::factory()->for($user)->create();
    CreditReservation::factory()->create(['generation_id' => $generation->id]);
    $user->wallet()->increment('reserved');

    return $generation;
}

test('forfeits the balance, removes the account data and leaves a tombstone', function () {
    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, 12);
    $generation = deletionHeldGeneration($user);
    Content::factory()->for($user)->create();
    CustomTone::factory()->for($user)->create();
    SocialAccount::factory()->for($user)->create();
    LoginEvent::factory()->for($user)->create();
    $payment = Payment::factory()->for($user)->create();
    DB::table('sessions')->insert(['id' => 's1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    expect(app(DeleteAccount::class)->handle($user))->toBeTrue();

    $forfeit = CreditTransaction::query()->where('type', CreditTransactionType::AccountDeletionForfeit)->sole();
    expect($forfeit->amount)->toBe(-12)
        ->and($forfeit->balance_after)->toBe(0)
        ->and(CreditReservation::query()->count())->toBe(0)
        ->and($user->wallet()->first())->balance->toBe(0)->reserved->toBe(0)
        ->and(Generation::query()->whereKey($generation->id)->exists())->toBeFalse()
        ->and(Content::query()->count())->toBe(0)
        ->and(CustomTone::query()->count())->toBe(0)
        ->and(SocialAccount::query()->count())->toBe(0)
        ->and(LoginEvent::query()->count())->toBe(0)
        ->and(DB::table('sessions')->count())->toBe(0)
        ->and(CreditTransaction::query()->where('user_id', $user->id)->count())->toBe(2)
        ->and(Payment::query()->whereKey($payment->id)->exists())->toBeTrue();

    expect($user->fresh())
        ->status->toBe(UserStatus::Deleted)
        ->name->toBe('')
        ->email->toBeNull()
        ->password->toBeNull()
        ->deleted_at->not->toBeNull();

    Queue::assertPushed(ExpireOpenCheckouts::class, fn (ExpireOpenCheckouts $job) => $job->userId === $user->id);
});

test('releases the credit of a generation before forfeiting the rest', function () {
    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, 3);
    $generation = deletionHeldGeneration($user);

    app(DeleteAccount::class)->handle($user);

    expect(CreditTransaction::query()->where('type', CreditTransactionType::AccountDeletionForfeit)->sole()->amount)->toBe(-3)
        ->and(CreditTransaction::query()->where('type', CreditTransactionType::Generation)->exists())->toBeFalse()
        ->and(CreditReservation::query()->where('generation_id', $generation->id)->exists())->toBeFalse();
});

test('a second deletion changes nothing', function () {
    $user = User::factory()->create();
    app(DeleteAccount::class)->handle($user);

    expect(app(DeleteAccount::class)->handle($user->fresh()))->toBeFalse();
    Queue::assertPushed(ExpireOpenCheckouts::class, 1);
});

test('a superadmin account is never deleted', function () {
    $admin = User::factory()->superAdmin()->create();

    expect(fn () => app(DeleteAccount::class)->handle($admin))->toThrow(AccountDeletionException::class)
        ->and($admin->fresh()->status)->toBe(UserStatus::Active);
});

test('the superadmin has no self-deletion', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)->delete(route('profile.destroy'), ['password' => 'password', 'confirmation' => 'DELETE'])->assertForbidden();

    expect($admin->fresh()->status)->toBe(UserStatus::Active);
});

test('users cannot delete their account during maintenance', function () {
    app(SettingsRepository::class)->update('maintenance', ['enabled' => true, 'message' => 'Back soon.']);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->delete(route('profile.destroy'), ['password' => 'password', 'confirmation' => 'DELETE'])
        ->assertSessionHasErrors(['password' => 'Back soon.']);

    expect($user->fresh()->status)->toBe(UserStatus::Active);
});

test('a user with ledger rows can delete their own account', function () {
    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, 20);

    $this->actingAs($user)
        ->delete(route('profile.destroy'), ['password' => 'password', 'confirmation' => 'DELETE'])
        ->assertRedirect('/');

    $this->assertGuest();
    expect($user->fresh()->status)->toBe(UserStatus::Deleted);
});

test('the checkout job expires only the pending sessions of the deleted user', function () {
    $user = User::factory()->create();
    $pending = Payment::factory()->for($user)->create(['stripe_session_id' => 'cs_test_pending']);
    Payment::factory()->for($user)->paid()->create(['stripe_session_id' => 'cs_test_paid']);
    $stripe = Mockery::mock(StripeCheckout::class);
    $stripe->shouldReceive('expire')->once()->with('cs_test_pending');

    (new ExpireOpenCheckouts($user->id))->handle($stripe);

    expect($pending->fresh()->status->value)->toBe('pending');
});

test('a session Stripe refuses to expire is left to the webhook, and the other sessions are still expired', function () {
    $user = User::factory()->create();
    $completed = Payment::factory()->for($user)->create(['stripe_session_id' => 'cs_test_completed']);
    Payment::factory()->for($user)->create(['stripe_session_id' => 'cs_test_open']);
    $stripe = Mockery::mock(StripeCheckout::class);
    $stripe->shouldReceive('expire')->once()->with('cs_test_completed')
        ->andThrow(InvalidRequestException::factory('Session is not in an expirable state.', 400, stripeCode: 'checkout_session_not_expirable'));
    $stripe->shouldReceive('expire')->once()->with('cs_test_open');
    Log::spy();

    (new ExpireOpenCheckouts($user->id))->handle($stripe);

    expect($completed->fresh()->status->value)->toBe('pending');
    Log::shouldHaveReceived('info')->once()->withArgs(fn (string $message, array $context) => $context === [
        'session_id' => 'cs_test_completed',
        'stripe_code' => 'checkout_session_not_expirable',
    ]);
});

test('an unverified user can delete their own account', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->delete(route('profile.destroy'), ['password' => 'password', 'confirmation' => 'DELETE'])
        ->assertRedirect('/');

    $this->assertGuest();
    expect($user->fresh()->status)->toBe(UserStatus::Deleted);
});
