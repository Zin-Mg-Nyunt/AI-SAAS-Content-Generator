<?php

use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Models\CreditPackage;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\StripeWebhookEvent;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

test('a new payment is pending and keeps its snapshot', function () {
    $payment = Payment::factory()->create()->fresh();

    expect($payment->status)->toBe(PaymentStatus::Pending)
        ->and($payment->package_snapshot['credits'])->toBe(50)
        ->and($payment->livemode)->toBeFalse()
        ->and($payment->paid_at)->toBeNull();
});

test('one purchase attempt can only make one payment per user', function () {
    $payment = Payment::factory()->create();

    expect(fn () => Payment::factory()->for($payment->user)->create(['purchase_request_id' => $payment->purchase_request_id]))
        ->toThrow(UniqueConstraintViolationException::class);

    // The same id from another user is a different attempt.
    Payment::factory()->create(['purchase_request_id' => $payment->purchase_request_id]);
    expect(Payment::query()->count())->toBe(2);
});

test('a Stripe session and a Stripe event can each be recorded once', function () {
    $payment = Payment::factory()->create();
    $event = ['stripe_event_id' => 'evt_1', 'type' => 'checkout.session.completed', 'livemode' => false];
    StripeWebhookEvent::query()->create($event);

    expect(fn () => Payment::factory()->create(['stripe_session_id' => $payment->stripe_session_id]))
        ->toThrow(UniqueConstraintViolationException::class)
        ->and(fn () => StripeWebhookEvent::query()->create($event))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('the database refuses an empty purchase or an unknown status', function (array $values) {
    $payment = Payment::factory()->create();

    expect(fn () => DB::table('payments')->where('id', $payment->id)->update($values))->toThrow(QueryException::class);
})->with([
    'no credits' => [['credits' => 0]],
    'no amount' => [['amount_cents' => 0]],
    'refunded' => [['status' => 'refunded']],
]);

test('a payment keeps its owner and its retired package', function () {
    $payment = Payment::factory()->create();

    expect(fn () => User::query()->whereKey($payment->user_id)->delete())->toThrow(QueryException::class);

    CreditPackage::query()->findOrFail($payment->package_id)->delete();
    expect($payment->fresh()->package)->not->toBeNull();
});
