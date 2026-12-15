<?php

use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Billing\Models\Payment;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Log;
use Stripe\ApiRequestor;
use Stripe\Exception\ApiConnectionException;
use Stripe\HttpClient\CurlClient;
use Tests\Support\FakeStripeServer;

beforeEach(function () {
    config(['services.stripe.mode' => 'test', 'services.stripe.secret' => 'sk_test_x']);
    ApiRequestor::setHttpClient($this->stripe = new FakeStripeServer);
    $this->payment = overduePayment();
});

afterEach(fn () => ApiRequestor::setHttpClient(CurlClient::instance()));

function overduePayment(array $attributes = []): Payment
{
    return Payment::factory()->create(['expires_at' => now()->subMinutes(6), ...$attributes]);
}

/** @return array{0: array<string, mixed>, 1: int} */
function sessionState(string $status, string $paymentStatus = 'unpaid'): array
{
    return [['id' => 'cs_x', 'object' => 'checkout.session', 'status' => $status, 'payment_status' => $paymentStatus], 200];
}

/** @return array{0: array<string, mixed>, 1: int} */
function stripeError(int $status): array
{
    return [['error' => ['type' => 'x', 'message' => 'sk_test_x']], $status];
}

test('a checkout that expired at Stripe is marked failed', function () {
    $this->stripe->answers = [sessionState('expired')];

    $this->artisan('payments:reconcile')->assertSuccessful();

    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Failed)
        ->and($this->stripe->requests[0]['url'])->toEndWith("/v1/checkout/sessions/{$this->payment->stripe_session_id}");
});

test('a checkout still open past its time is closed, and checked again next run', function () {
    $this->stripe->answers = [sessionState('open'), sessionState('expired'), sessionState('expired')];

    $this->artisan('payments:reconcile');
    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and($this->stripe->requests[1]['url'])->toEndWith('/expire');

    $this->artisan('payments:reconcile');
    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Failed);
});

test('a paid checkout without a webhook is reported once and never credited', function () {
    Log::spy();
    $this->stripe->answers = [sessionState('complete', 'paid')];

    $this->artisan('payments:reconcile');
    $this->artisan('payments:reconcile');

    $payment = $this->payment->fresh();
    expect($payment->status)->toBe(PaymentStatus::Pending)
        ->and($payment->stripe_paid_detected_at)->not->toBeNull()
        ->and(CreditTransaction::query()->count())->toBe(0);
    Log::shouldHaveReceived('critical')->once();
});

test('a delayed payment that has not settled is left alone', function () {
    $this->stripe->answers = [sessionState('complete')];

    $this->artisan('payments:reconcile');

    expect($this->payment->fresh()->only(['status', 'stripe_paid_detected_at']))
        ->toBe(['status' => PaymentStatus::Pending, 'stripe_paid_detected_at' => null]);
});

test('a payment that never got a checkout is marked failed without asking Stripe', function () {
    $this->payment->update(['stripe_session_id' => null]);

    $this->artisan('payments:reconcile');

    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Failed)->and($this->stripe->requests)->toBe([]);
});

test('payments that are not overdue, not pending or of the other mode are left alone', function (array $attributes) {
    $this->payment->update($attributes);

    $this->artisan('payments:reconcile')->assertSuccessful();

    expect($this->stripe->requests)->toBe([]);
})->with([
    'still in the grace time' => [fn () => ['expires_at' => now()->subMinutes(4)]],
    'paid' => [['status' => 'paid']],
    'failed' => [['status' => 'failed']],
    'live' => [['livemode' => true]],
]);

test('a problem with one session does not stop the others', function () {
    $second = overduePayment();
    $this->stripe->answers = [stripeError(404), sessionState('expired')];

    $this->artisan('payments:reconcile')->assertSuccessful();

    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and($second->fresh()->status)->toBe(PaymentStatus::Failed);
});

test('when Stripe is unavailable the run stops, nothing changes and no key is logged', function (Closure $answer) {
    Log::spy();
    overduePayment();
    $this->stripe->answers = [$answer()];

    $this->artisan('payments:reconcile')->assertFailed();

    expect(Payment::query()->where('status', 'pending')->count())->toBe(2)
        ->and($this->stripe->requests)->toHaveCount(1);
    Log::shouldHaveReceived('error')->once()->withArgs(fn ($message, $context) => ! str_contains(json_encode($context), 'sk_test'));
})->with([
    'no answer' => [fn () => new ApiConnectionException('timeout')],
    'wrong key' => [fn () => stripeError(401)],
    'too many requests' => [fn () => stripeError(429)],
    'Stripe error' => [fn () => stripeError(500)],
]);

test('a webhook that lands during the check wins', function (string $state) {
    $payment = $this->payment;
    $this->stripe->answers = [[[
        'id' => 'cs_x', 'object' => 'checkout.session', 'status' => $state, 'payment_status' => 'paid',
        // Runs while the request is "on its way".
        'x' => new class($payment) implements JsonSerializable
        {
            public function __construct(private Payment $payment) {}

            public function jsonSerialize(): string
            {
                Payment::query()->whereKey($this->payment->id)->update(['status' => 'paid']);

                return '';
            }
        },
    ], 200]];

    $this->artisan('payments:reconcile');

    expect($payment->fresh()->status)->toBe(PaymentStatus::Paid)
        ->and($payment->fresh()->stripe_paid_detected_at)->toBeNull();
})->with(['expired', 'complete']);

test('without a Stripe key it does nothing', function () {
    config(['services.stripe.secret' => null]);

    $this->artisan('payments:reconcile')->assertSuccessful();

    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Pending);
});

test('it runs every ten minutes', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command ?? '', 'payments:reconcile'));

    expect($event?->expression)->toBe('*/10 * * * *')->and($event->runInBackground)->toBeTrue();
});
