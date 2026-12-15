<?php

use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\Models\CreditPackage;
use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Billing\Models\Payment;
use App\Domain\Content\Models\Content;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->package = CreditPackage::factory()->create(['name' => 'Starter', 'credits' => 50, 'price_cents' => 499]);
    $this->ledger = app(CreditLedger::class);
    $this->payment = fn (array $attributes = [], ?User $owner = null) => Payment::factory()
        ->for($owner ?? $this->user)->create(['package_id' => $this->package->id, ...$attributes]);
    $this->props = fn (array $query = []): array => $this->actingAs($this->user)
        ->get(route('billing', $query))->assertOk()->viewData('page')['props'];
    $this->rows = fn (array $query = []): array => ($this->props)($query)['transactions']['data'];
});

/** A paid purchase as the webhook leaves it. */
function purchase(Payment $payment): Payment
{
    $payment->forceFill(['status' => 'paid', 'credit_outcome' => 'granted', 'paid_at' => now(), 'credited_at' => now()])->save();
    app(CreditLedger::class)->creditForPurchase($payment->user, $payment);

    return $payment;
}

test('a guest is sent to sign in', function () {
    $this->get(route('billing'))->assertRedirect();
});

test('an unverified user can open the page', function () {
    $this->actingAs(User::factory()->unverified()->create())->get(route('billing'))->assertOk();
});

test('it shows the balance, active packages and an empty history', function () {
    CreditPackage::factory()->create(['is_active' => false]);
    DB::table('wallets')->where('user_id', $this->user->id)->update(['balance' => 7, 'reserved' => 1]);

    $this->actingAs($this->user)->get(route('billing'))->assertInertia(fn (Assert $page) => $page
        ->component('user/Billing')
        ->where('balance', ['balance' => 7, 'reserved' => 1, 'available' => 6])
        ->where('totalPurchased', 0)
        ->has('packages', 1)
        ->where('packages.0.id', $this->package->id)
        ->where('selectedPackageId', null)
        ->has('transactions.data', 0)
        ->where('checkout', null)
        ->where('stripeTestMode', true));
});

test('the test payment note goes away in live mode', function () {
    config(['services.stripe.mode' => 'live']);

    expect(($this->props)()['stripeTestMode'])->toBeFalse();
});

test('a package from the address is selected only while it is for sale', function () {
    $retired = CreditPackage::factory()->create(['is_active' => false]);

    expect(($this->props)(['package' => $this->package->id])['selectedPackageId'])->toBe($this->package->id)
        ->and(($this->props)(['package' => $retired->id])['selectedPackageId'])->toBeNull()
        ->and(($this->props)(['package' => 'x'])['selectedPackageId'])->toBeNull();
});

test('the history joins credit changes and unpaid payments, newest first, each once', function () {
    $this->travelTo('2026-11-01 08:00:00');
    $this->ledger->grant($this->user, 20);
    $this->travel(1)->minutes();
    $paid = purchase(($this->payment)());
    $this->travel(1)->minutes();
    $failed = ($this->payment)(['status' => 'failed']);
    $this->travel(1)->minutes();
    $pending = ($this->payment)();

    $rows = ($this->rows)();

    expect(array_column($rows, 'payment_status'))->toBe(['pending', 'failed', 'paid', null])
        ->and(array_column($rows, 'credits'))->toBe([0, 0, 50, 20])
        ->and(array_column($rows, 'balance_after'))->toBe([null, null, 70, 20])
        ->and($rows[0]['key'])->toBe("payment:{$pending->id}")
        ->and($rows[1]['key'])->toBe("payment:{$failed->id}")
        ->and($rows[2])->toMatchArray([
            'type' => 'purchase', 'description' => 'Starter · 50 credits',
            'amount_cents' => $paid->amount_cents, 'currency' => 'usd', 'content_id' => null, 'content_deleted' => false,
        ])
        ->and($rows[3])->toMatchArray(['type' => 'signup_bonus', 'description' => 'Signup bonus', 'amount_cents' => null]);
});

test('a generation links to its content, or says it was deleted', function () {
    $content = Content::factory()->create(['title' => 'Cold brew launch', 'user_id' => $this->user->id]);
    $this->ledger->grant($this->user, 5);
    $this->ledger->debitForGeneration($this->user, $content->generation_id, 1);

    expect(($this->rows)(['type' => 'generation'])[0])->toMatchArray([
        'description' => 'Cold brew launch', 'content_id' => $content->id, 'content_deleted' => false, 'credits' => -1,
    ]);

    $content->delete();

    expect(($this->rows)(['type' => 'generation'])[0])->toMatchArray([
        'description' => 'Content deleted', 'content_id' => null, 'content_deleted' => true,
    ]);
});

test('an adjustment shows its reason, and a charged cancel is not deleted content', function () {
    $this->ledger->adjust($this->user, 3, User::factory()->superAdmin()->create(), 'Compensation');
    $this->ledger->debitForGeneration($this->user, '01JDGENERATION000000000000', 1, cancelledAfterOutput: true);

    expect(($this->rows)(['type' => 'admin_adjustment'])[0]['description'])->toBe('Compensation')
        ->and(($this->rows)(['type' => 'generation'])[0])->toMatchArray(['type' => 'generation_cancelled', 'content_deleted' => false]);
});

test('the type filter', function (string $type, array $expected) {
    $this->ledger->grant($this->user, 20);
    $this->ledger->debitForGeneration($this->user, '01JDGENERATION000000000000', 1);
    purchase(($this->payment)());
    ($this->payment)();

    $types = array_column(($this->rows)(['type' => $type]), 'type');
    sort($types);
    expect($types)->toBe($expected);
})->with([
    'purchases include unpaid ones' => ['purchase', ['purchase', 'purchase']],
    'generation' => ['generation', ['generation']],
    'signup bonus' => ['signup_bonus', ['signup_bonus']],
    'adjustment' => ['admin_adjustment', []],
    'unknown is ignored' => ['nonsense', ['generation', 'purchase', 'purchase', 'signup_bonus']],
]);

test('dates are whole days in the visitor time zone', function (?string $tz, int $expected) {
    // 18:00 UTC on the 10th is already the 11th in Yangon (UTC+6:30).
    ($this->payment)(['created_at' => '2026-11-10 18:00:00']);
    // 17:00 UTC is still the 10th there.
    ($this->payment)(['created_at' => '2026-11-10 17:00:00']);
    ($this->payment)(['created_at' => '2026-11-12 00:00:00']);

    expect(($this->rows)(['from' => '2026-11-10', 'to' => '2026-11-10', 'tz' => $tz]))->toHaveCount($expected);
})->with([
    'UTC by default' => [null, 2],
    'Yangon, in minutes' => ['390', 1],
    'New York' => ['-300', 2],
    'nonsense is UTC' => ['Mars/Base', 2],
    'out of range is UTC' => ['9999', 2],
]);

test('invalid dates are ignored', function () {
    ($this->payment)();

    expect(($this->rows)(['from' => '2026-13-40', 'to' => ['x']]))->toHaveCount(1);
});

test('it pages by 20 and keeps the filters in the links', function () {
    foreach (range(1, 21) as $number) {
        ($this->payment)();
    }

    $transactions = ($this->props)(['type' => 'purchase'])['transactions'];

    expect($transactions['data'])->toHaveCount(20)
        ->and($transactions['total'])->toBe(21)
        ->and($transactions['next_page_url'])->toContain('type=purchase');
});

test('other people never appear', function () {
    $other = User::factory()->create();
    purchase(($this->payment)(owner: $other));
    $foreign = ($this->payment)(owner: $other);

    $props = ($this->props)(['checkout' => 'success', 'payment' => $foreign->id]);

    expect($props['transactions']['data'])->toBe([])
        ->and($props['totalPurchased'])->toBe(0)
        ->and($props['checkout'])->toBeNull()
        ->and($props['selectedPackageId'])->toBeNull();
});

test('the return from Stripe reports the payment and adds no credits', function (string $status) {
    $payment = ($this->payment)(['status' => $status]);

    $props = ($this->props)(['checkout' => 'success', 'payment' => $payment->id]);

    expect($props['checkout'])->toMatchArray(['status' => $status, 'package_name' => 'Starter', 'credits' => 50, 'amount_cents' => 499])
        ->and($props['selectedPackageId'])->toBe($this->package->id)
        ->and($props['balance']['balance'])->toBe(0)
        ->and(CreditTransaction::query()->count())->toBe(0);
})->with(['pending', 'failed']);

test('a cancelled return says so, unless the payment was made', function () {
    $payment = ($this->payment)();
    $query = ['checkout' => 'cancel', 'payment' => $payment->id];

    expect(($this->props)($query)['checkout'])->toBe(['status' => 'cancelled']);

    purchase($payment);

    expect(($this->props)($query)['checkout']['status'])->toBe('paid');
});

test('the return needs a known payment', function (array $query) {
    expect(($this->props)($query)['checkout'])->toBeNull();
})->with([
    'none' => [['checkout' => 'success']],
    'unknown' => [['checkout' => 'success', 'payment' => '999999']],
    'not a number' => [['checkout' => 'success', 'payment' => 'abc']],
    'unknown return' => [['checkout' => 'x', 'payment' => '1']],
]);

test('total purchased counts purchases only', function () {
    $this->ledger->grant($this->user, 20);
    purchase(($this->payment)());
    purchase(($this->payment)());

    expect(($this->props)()['totalPurchased'])->toBe(100);
});
