<?php

use App\Domain\Admin\SettingsRepository;
use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Models\CreditPackage;
use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Billing\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Stripe\ApiRequestor;
use Stripe\Exception\ApiConnectionException;
use Stripe\HttpClient\CurlClient;
use Tests\Support\FakeStripeServer;

/** @return array{0: array<string, mixed>, 1: int} */
function stripeSession(string $status = 'open', string $id = 'cs_test_1'): array
{
    return [[
        'id' => $id,
        'object' => 'checkout.session',
        'status' => $status,
        'url' => $status === 'open' ? "https://checkout.stripe.com/c/pay/{$id}" : null,
    ], 200];
}

beforeEach(function () {
    config(['services.stripe' => [
        'mode' => 'test', 'key' => 'pk_test_x', 'secret' => 'sk_test_x', 'webhook_secret' => 'whsec_x', 'currency' => 'usd',
    ]]);
    ApiRequestor::setHttpClient($this->stripe = new FakeStripeServer);

    $this->user = User::factory()->create();
    $this->package = CreditPackage::factory()->create(['name' => 'Starter', 'credits' => 50, 'price_cents' => 499]);
    $this->attempt = (string) Str::uuid();
    $this->buy = fn (array $overrides = []) => $this->actingAs($this->user)->postJson(route('billing.checkout'), [
        'package_id' => $this->package->id,
        'purchase_request_id' => $this->attempt,
        ...$overrides,
    ]);
});

afterEach(fn () => ApiRequestor::setHttpClient(CurlClient::instance()));

test('it makes a pending payment and a session priced from the database', function () {
    $this->freezeSecond();
    $this->stripe->answers = [stripeSession()];

    ($this->buy)(['amount_cents' => 1, 'price_cents' => 1, 'credits' => 9999])
        ->assertOk()
        ->assertExactJson(['checkout_url' => 'https://checkout.stripe.com/c/pay/cs_test_1']);

    $payment = Payment::query()->sole();
    expect($payment->status)->toBe(PaymentStatus::Pending)
        ->and($payment->user_id)->toBe($this->user->id)
        ->and($payment->credits)->toBe(50)
        ->and($payment->amount_cents)->toBe(499)
        ->and($payment->package_snapshot)->toEqual(['name' => 'Starter', 'credits' => 50, 'price_cents' => 499, 'currency' => 'usd'])
        ->and($payment->livemode)->toBeFalse()
        ->and($payment->stripe_session_id)->toBe('cs_test_1');

    $params = $this->stripe->requests[0]['params'];
    expect($params['mode'])->toBe('payment')
        ->and($params['line_items'][0]['price_data']['unit_amount'])->toBe(499)
        ->and($params['line_items'][0]['price_data']['currency'])->toBe('usd')
        ->and($params['metadata']['payment_id'])->toBe((string) $payment->id)
        ->and($params['expires_at'])->toBe(now()->addMinutes(32)->timestamp)
        ->and(implode("\n", $this->stripe->requests[0]['headers']))->toContain("Idempotency-Key: checkout:{$payment->id}:{$this->attempt}")
        ->and(json_encode($params))->not->toContain($this->user->email);
    expect(CreditTransaction::query()->count())->toBe(0);
});

test('Stripe is never called inside a database transaction', function () {
    // RefreshDatabase itself holds one.
    $before = DB::transactionLevel();
    $this->stripe->answers = [stripeSession()];

    ($this->buy)()->assertOk();

    expect($this->stripe->transactionLevel)->toBe($before);
});

test('repeating an attempt returns the same checkout', function () {
    $this->stripe->answers = [stripeSession(), stripeSession()];

    $first = ($this->buy)()->json('checkout_url');
    $second = ($this->buy)(['purchase_request_id' => strtoupper($this->attempt)])->assertOk()->json('checkout_url');

    expect($second)->toBe($first)
        ->and(Payment::query()->count())->toBe(1)
        ->and($this->stripe->requests[1]['method'])->toBe('get');
});

test('a repeat keeps the original price, even for a package retired since', function () {
    $this->stripe->answers = [stripeSession(), stripeSession()];
    ($this->buy)();
    $this->package->update(['price_cents' => 999, 'is_active' => false]);

    ($this->buy)()->assertOk();

    expect(Payment::query()->sole()->amount_cents)->toBe(499);
});

test('after a lost answer the retry sends the identical request', function () {
    $this->stripe->answers = [new ApiConnectionException('timeout'), stripeSession()];

    ($this->buy)()->assertStatus(502)->assertJsonPath('code', 'stripe_unavailable');
    expect(Payment::query()->sole()->status)->toBe(PaymentStatus::Pending);

    $this->travel(20)->seconds();
    ($this->buy)()->assertOk();

    $key = fn (array $request) => collect($request['headers'])->first(fn ($header) => str_starts_with((string) $header, 'Idempotency-Key'));
    expect($this->stripe->requests[1]['params'])->toBe($this->stripe->requests[0]['params'])
        ->and($key($this->stripe->requests[1]))->toBe($key($this->stripe->requests[0]))
        ->and(Payment::query()->count())->toBe(1);
});

test('a payment id reused after a database rebuild gets a new Stripe key', function () {
    $this->stripe->answers = [stripeSession(), stripeSession(id: 'cs_test_2')];
    ($this->buy)()->assertOk();

    $paymentId = Payment::query()->sole()->id;
    Payment::query()->delete();
    Payment::creating(fn (Payment $payment) => $payment->id = $paymentId);
    ($this->buy)(['purchase_request_id' => (string) Str::uuid()])->assertOk();

    $key = fn (array $request) => collect($request['headers'])->first(fn ($header) => str_starts_with((string) $header, 'Idempotency-Key'));
    expect(Payment::query()->sole()->id)->toBe($paymentId)
        ->and($key($this->stripe->requests[1]))->not->toBe($key($this->stripe->requests[0]));
});

test('two deliberate purchases are separate payments', function () {
    $this->stripe->answers = [stripeSession(), stripeSession(id: 'cs_test_2')];

    ($this->buy)()->assertOk();
    ($this->buy)(['purchase_request_id' => (string) Str::uuid()])->assertOk();

    expect(Payment::query()->pluck('stripe_session_id')->all())->toEqualCanonicalizing(['cs_test_1', 'cs_test_2']);
});

test('another user with the same request id gets a payment of their own', function () {
    $this->stripe->answers = [stripeSession(), stripeSession(id: 'cs_test_2')];
    ($this->buy)()->assertOk();

    $this->user = User::factory()->create();
    ($this->buy)()->assertOk()->assertJsonPath('checkout_url', 'https://checkout.stripe.com/c/pay/cs_test_2');

    expect(Payment::query()->count())->toBe(2);
});

test('a finished attempt does not go back to Stripe', function (string $state, string $code) {
    $payment = Payment::factory()->for($this->user)->for($this->package, 'package')->{$state}()->create(['purchase_request_id' => $this->attempt]);

    ($this->buy)()->assertStatus(409)->assertJsonPath('code', $code);

    expect($this->stripe->requests)->toBe([])->and($payment->fresh()->status)->toBe($payment->status);
})->with([['paid', 'purchase_complete'], ['failed', 'purchase_ended']]);

test('a session that ended at Stripe is refused and the payment waits for the webhook', function (string $status, string $code) {
    $this->stripe->answers = [stripeSession(), stripeSession($status)];
    ($this->buy)();

    ($this->buy)()->assertStatus(409)->assertJsonPath('code', $code);

    expect(Payment::query()->sole()->status)->toBe(PaymentStatus::Pending);
})->with([['complete', 'purchase_complete'], ['expired', 'purchase_ended']]);

test('an attempt cannot change its package or Stripe mode', function () {
    $this->stripe->answers = [stripeSession()];
    ($this->buy)();
    $other = CreditPackage::factory()->create();

    ($this->buy)(['package_id' => $other->id])->assertStatus(409)->assertJsonPath('code', 'purchase_ended');

    Payment::query()->sole()->update(['livemode' => true]);
    ($this->buy)()->assertStatus(409);
});

test('a request Stripe refuses ends the attempt; the log shows no key', function () {
    Log::spy();
    $this->stripe->answers = [[['error' => ['type' => 'invalid_request_error', 'message' => 'Bad key sk_test_x', 'code' => 'amount_too_small']], 400]];

    ($this->buy)()->assertStatus(409)->assertJsonPath('code', 'purchase_ended');

    expect(Payment::query()->sole()->status)->toBe(PaymentStatus::Failed);
    Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => $context['stripe_code'] === 'amount_too_small'
        && ! str_contains(json_encode([$message, $context]), 'sk_test_x'));
});

test('other Stripe errors leave the payment pending', function (int $status) {
    $this->stripe->answers = [[['error' => ['type' => 'api_error', 'message' => 'x']], $status]];

    ($this->buy)()->assertStatus(502);

    expect(Payment::query()->sole()->status)->toBe(PaymentStatus::Pending);
})->with([401, 409, 429, 500]);

test('a repeat does not call Stripe while the first is still waiting', function () {
    config(['billing.stripe_timeout_seconds' => 1]);
    $payment = Payment::factory()->for($this->user)->for($this->package, 'package')
        ->create(['purchase_request_id' => $this->attempt, 'stripe_session_id' => null]);
    Cache::lock("checkout:{$payment->id}", 60)->get();

    ($this->buy)()->assertStatus(502);

    expect($this->stripe->requests)->toBe([]);
});

test('an unavailable package is refused', function () {
    $this->package->update(['is_active' => false]);
    ($this->buy)()->assertStatus(422)->assertJsonValidationErrors('package_id');

    $this->package->delete();
    ($this->buy)()->assertStatus(422);
    ($this->buy)(['package_id' => 999999])->assertStatus(422);

    expect(Payment::query()->count())->toBe(0);
});

test('the request needs a package and a uuid', function () {
    ($this->buy)(['package_id' => null, 'purchase_request_id' => 'nope'])
        ->assertStatus(422)->assertJsonValidationErrors(['package_id', 'purchase_request_id']);
});

test('only a signed-in, verified user can buy', function () {
    $this->postJson(route('billing.checkout'))->assertUnauthorized();

    $this->user = User::factory()->unverified()->create();
    ($this->buy)()->assertForbidden();

    expect(Payment::query()->count())->toBe(0);
});

test('maintenance blocks purchases, admins included', function () {
    app(SettingsRepository::class)->update('maintenance', ['enabled' => true, 'message' => 'Back soon']);
    ($this->buy)()->assertStatus(423)->assertJsonPath('message', 'Back soon');

    $this->user->forceFill(['role' => 'superadmin'])->save();
    ($this->buy)()->assertStatus(423);
});

test('without Stripe keys purchases are unavailable', function () {
    config(['services.stripe.secret' => null]);

    ($this->buy)()->assertStatus(503)->assertJsonPath('code', 'payments_unavailable');
    expect(Payment::query()->count())->toBe(0);
});

test('a user may start five checkouts a minute', function () {
    config(['services.stripe.secret' => null]);

    foreach (range(1, 5) as $ignored) {
        ($this->buy)()->assertStatus(503);
    }

    ($this->buy)()->assertStatus(429)->assertJsonPath('code', 'rate_limited');
});

test('the superadmin buys credits for their own wallet like any user', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->stripe->answers = [stripeSession()];

    $this->actingAs($admin)->postJson(route('billing.checkout'), [
        'package_id' => $this->package->id,
        'purchase_request_id' => $this->attempt,
    ])->assertOk()->assertJsonPath('checkout_url', 'https://checkout.stripe.com/c/pay/cs_test_1');

    expect(Payment::query()->sole()->user_id)->toBe($admin->id);
});
