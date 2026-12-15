<?php

use App\Domain\Admin\SettingsRepository;
use App\Domain\Billing\Enums\CreditOutcome;
use App\Domain\Billing\Enums\CreditTransactionType;
use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\StripeWebhookEvent;
use App\Notifications\PaymentReceipt;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

const PAID_EVENT = 'checkout.session.completed';

beforeEach(function () {
    config(['services.stripe.mode' => 'test', 'services.stripe.webhook_secret' => 'whsec_test']);
    $this->payment = Payment::factory()->create(['credits' => 50, 'amount_cents' => 499]);
    $this->user = $this->payment->user;
});

/** @return array<string, mixed> */
function stripeEvent(string $type = PAID_EVENT, array $session = [], string $id = 'evt_1', bool $livemode = false): array
{
    $payment = test()->payment;

    return [
        'id' => $id,
        'object' => 'event',
        'type' => $type,
        'livemode' => $livemode,
        'data' => ['object' => [
            'id' => $payment->stripe_session_id,
            'object' => 'checkout.session',
            'amount_total' => 499,
            'currency' => 'usd',
            'payment_status' => 'paid',
            'payment_intent' => 'pi_1',
            'metadata' => ['payment_id' => (string) $payment->id],
            ...$session,
        ]],
    ];
}

function deliver(array $event, string $secret = 'whsec_test', ?int $time = null)
{
    $body = json_encode($event);
    $time ??= time();
    $signature = hash_hmac('sha256', "{$time}.{$body}", $secret);

    return test()->call('POST', '/stripe/webhook', server: [
        'HTTP_STRIPE_SIGNATURE' => "t={$time},v1={$signature}",
        'CONTENT_TYPE' => 'application/json',
    ], content: $body);
}

function expectNothingGranted(): void
{
    expect(CreditTransaction::query()->count())->toBe(0)
        ->and(test()->user->wallet->fresh()->balance)->toBe(0);
}

function expectGrantedOnce(): void
{
    expect(CreditTransaction::query()->count())->toBe(1)
        ->and(test()->user->wallet->fresh()->balance)->toBe(50);
}

test('a paid checkout adds its credits', function () {
    deliver(stripeEvent())->assertOk();

    $payment = $this->payment->fresh();
    expect($payment->status)->toBe(PaymentStatus::Paid)
        ->and($payment->credit_outcome)->toBe(CreditOutcome::Granted)
        ->and($payment->stripe_payment_intent_id)->toBe('pi_1')
        ->and($payment->paid_at)->not->toBeNull()
        ->and($payment->credited_at)->not->toBeNull();

    $row = CreditTransaction::query()->sole();
    expect($row->type)->toBe(CreditTransactionType::Purchase)
        ->and($row->amount)->toBe(50)
        ->and($row->reference_type)->toBe('payment')
        ->and($row->reference_id)->toBe((string) $payment->id);
    expectGrantedOnce();
    expect(StripeWebhookEvent::query()->sole()->stripe_event_id)->toBe('evt_1');
});

test('the same event delivered twice adds credits once', function () {
    deliver(stripeEvent())->assertOk();
    deliver(stripeEvent())->assertOk();

    expectGrantedOnce();
});

test('two different paid events for one payment add credits once', function () {
    deliver(stripeEvent())->assertOk();
    deliver(stripeEvent('checkout.session.async_payment_succeeded', id: 'evt_2'))->assertOk();

    expectGrantedOnce();
});

test('a wrong, missing or old signature is refused', function (Closure $send) {
    $send()->assertStatus(400);

    expectNothingGranted();
    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and(StripeWebhookEvent::query()->count())->toBe(0);
})->with([
    'wrong secret' => [fn () => deliver(stripeEvent(), 'whsec_other')],
    'empty secret' => [fn () => deliver(stripeEvent(), '')],
    'old' => [fn () => deliver(stripeEvent(), time: time() - 600)],
    'none' => [fn () => test()->postJson('/stripe/webhook', stripeEvent())],
]);

test('nothing is accepted while the webhook secret is not set', function () {
    config(['services.stripe.webhook_secret' => null]);

    deliver(stripeEvent(), '')->assertStatus(503);
    expectNothingGranted();
});

test('an event of the other mode is ignored', function () {
    deliver(stripeEvent(livemode: true))->assertOk();

    expectNothingGranted();
    expect(StripeWebhookEvent::query()->count())->toBe(0);
});

test('a payment that does not match is not credited and is logged as critical', function (array $session) {
    Log::spy();

    deliver(stripeEvent(session: $session))->assertOk();

    expectNothingGranted();
    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Pending);
    Log::shouldHaveReceived('critical')->once();
})->with([
    'amount' => [['amount_total' => 1]],
    'currency' => [['currency' => 'mmk']],
    'session' => [['id' => 'cs_test_other']],
    'free' => [['payment_status' => 'no_payment_required', 'amount_total' => 0]],
    'unknown payment' => [['metadata' => ['payment_id' => '999999']]],
    'malformed payment id' => [['metadata' => ['payment_id' => '1 or 1']]],
]);

test('a delayed payment adds credits only when it succeeds', function () {
    deliver(stripeEvent(session: ['payment_status' => 'unpaid']))->assertOk();
    expectNothingGranted();
    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Pending);

    deliver(stripeEvent('checkout.session.async_payment_succeeded', id: 'evt_2'))->assertOk();
    expectGrantedOnce();
});

test('an expired or failed checkout marks the payment failed', function (string $type) {
    deliver(stripeEvent($type, ['payment_status' => 'unpaid']))->assertOk();

    expectNothingGranted();
    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Failed);
})->with(['checkout.session.expired', 'checkout.session.async_payment_failed']);

test('a late expired event never undoes a paid payment', function () {
    deliver(stripeEvent());
    deliver(stripeEvent('checkout.session.expired', id: 'evt_2'))->assertOk();

    expectGrantedOnce();
    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Paid);
});

test('the expiry of another session leaves the payment alone', function () {
    deliver(stripeEvent('checkout.session.expired', ['id' => 'cs_test_other']))->assertOk();

    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Pending);
});

test('money received for a failed payment is reported, not credited', function () {
    Log::spy();
    $this->payment->update(['status' => PaymentStatus::Failed]);

    deliver(stripeEvent())->assertOk();

    expectNothingGranted();
    Log::shouldHaveReceived('critical')->once();
});

test('a deleted account gets no credits, but the payment is recorded', function () {
    Log::spy();
    $this->user->forceFill(['status' => 'deleted'])->save();

    deliver(stripeEvent())->assertOk();
    deliver(stripeEvent('checkout.session.async_payment_succeeded', id: 'evt_2'))->assertOk();

    expectNothingGranted();
    $payment = $this->payment->fresh();
    expect($payment->status)->toBe(PaymentStatus::Paid)
        ->and($payment->credit_outcome)->toBe(CreditOutcome::NotGrantedAccountDeleted)
        ->and($payment->credited_at)->toBeNull();
    Log::shouldHaveReceived('critical')->once()
        ->withArgs(fn ($message, $context) => $message === 'Payment received for a deleted account'
            && array_keys($context) === ['event_id', 'payment_id', 'stripe_session_id']);
});

test('a suspended user still gets the credits they paid for', function () {
    $this->user->forceFill(['suspended_permanently' => true])->save();

    deliver(stripeEvent())->assertOk();

    expectGrantedOnce();
});

test('other events are acknowledged and ignored', function () {
    deliver(stripeEvent('charge.refunded'))->assertOk();
    deliver(stripeEvent(session: ['metadata' => []], id: 'evt_2'))->assertOk();

    expectNothingGranted();
    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Pending);
});

test('a failure rolls everything back, so the next delivery works', function () {
    // The ledger's unique key refuses a second credit for this payment.
    $block = fn () => CreditTransaction::query()->getQuery()->insert([
        'user_id' => $this->user->id, 'type' => 'purchase', 'amount' => 50, 'balance_before' => 0, 'balance_after' => 50,
        'reference_type' => 'payment', 'reference_id' => (string) $this->payment->id,
    ]);
    $block();

    $this->withoutExceptionHandling();
    expect(fn () => deliver(stripeEvent()))->toThrow(UniqueConstraintViolationException::class);
    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and(StripeWebhookEvent::query()->count())->toBe(0)
        ->and($this->user->wallet->fresh()->balance)->toBe(0);

    CreditTransaction::query()->getQuery()->delete();
    deliver(stripeEvent())->assertOk();
    expectGrantedOnce();
});

test('payments are credited during maintenance', function () {
    app(SettingsRepository::class)->update('maintenance', ['enabled' => true, 'message' => 'x']);

    deliver(stripeEvent())->assertOk();

    expectGrantedOnce();
});

test('two purchases are each credited', function () {
    deliver(stripeEvent())->assertOk();
    $this->payment = Payment::factory()->for($this->user)->create();
    deliver(stripeEvent(id: 'evt_2'))->assertOk();

    expect($this->user->wallet->fresh()->balance)->toBe(100);
});

test('one receipt is sent for a credited payment, however often Stripe reports it', function () {
    Notification::fake();

    deliver(stripeEvent());
    deliver(stripeEvent());
    deliver(stripeEvent('checkout.session.async_payment_succeeded', id: 'evt_2'));

    Notification::assertSentToTimes($this->user, PaymentReceipt::class, 1);
});

test('no receipt is sent when no credits were added', function (Closure $event) {
    Notification::fake();

    $event();

    Notification::assertNothingSent();
})->with([
    'expired' => [fn () => deliver(stripeEvent('checkout.session.expired'))],
    'mismatch' => [fn () => deliver(stripeEvent(session: ['amount_total' => 1]))],
    'deleted account' => [function () {
        test()->user->forceFill(['status' => 'deleted'])->save();
        deliver(stripeEvent());
    }],
]);

test('a receipt that cannot be sent does not affect the credits', function () {
    Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('mail down'));

    deliver(stripeEvent())->assertOk();

    expectGrantedOnce();
});
