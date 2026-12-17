<?php

use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\Enums\CreditOutcome;
use App\Domain\Billing\Enums\CreditTransactionType;
use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Jobs\ExpireOpenCheckouts;
use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\ReservationService;
use App\Domain\Generation\GenerationLifecycle;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Run\RunGeneration;
use App\Domain\Identity\Actions\DeleteAccount;
use App\Domain\Identity\Actions\VerifyEmailAddress;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Providers\Models\AiProvider;
use App\Domain\Providers\Models\AiProviderModel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Concurrently;

/*
 * Races around money and account state (HLD C9 "Duplicate-payment prevention", "Payments and
 * account deletion", "Account deletion", "One signup bonus per email"; F-04, F-Q2, F-12). Each
 * step runs in its own process. After every race the ledger must still match every wallet.
 */

beforeEach(function () {
    config(['services.stripe.mode' => 'test', 'services.stripe.webhook_secret' => 'whsec_test']);
    Notification::fake();
    Queue::fake([ExpireOpenCheckouts::class]);
});

/** A signed Stripe webhook request for a paid checkout of `$payment`. */
function racedWebhook(Payment $payment, string $eventId, string $type = 'checkout.session.completed'): Closure
{
    $body = json_encode([
        'id' => $eventId,
        'object' => 'event',
        'type' => $type,
        'livemode' => false,
        'data' => ['object' => [
            'id' => $payment->stripe_session_id,
            'object' => 'checkout.session',
            'amount_total' => $payment->amount_cents,
            'currency' => 'usd',
            'payment_status' => 'paid',
            'payment_intent' => 'pi_1',
            'metadata' => ['payment_id' => (string) $payment->id],
        ]],
    ]);

    return function () use ($body) {
        $time = time();
        $signature = hash_hmac('sha256', "{$time}.{$body}", 'whsec_test');

        return test()->call('POST', '/stripe/webhook', server: [
            'HTTP_STRIPE_SIGNATURE' => "t={$time},v1={$signature}",
            'CONTENT_TYPE' => 'application/json',
        ], content: $body)->status();
    };
}

/** Every step finished without an error, so no deadlock or lock wait timeout either. */
function expectNoStepFailed(array $results): void
{
    expect(collect($results)->where('ok', false)->pluck('error')->all())->toBe([]);
}

function expectLedgerMatchesWallets(): void
{
    test()->artisan('app:check-credit-consistency')->assertSuccessful();
}

/** A user with `$credits` and a generation in `$state` that holds one of them. */
function deletableUserWithGeneration(string $state, int $credits = 5, ?int $modelId = null): Generation
{
    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, $credits);
    $factory = Generation::factory()->for($user)->state(['provider_model_id' => $modelId]);
    $generation = match ($state) {
        'streaming' => $factory->streaming()->create(),
        default => $factory->create(),
    };

    DB::transaction(function () use ($user, $generation) {
        [, $wallet] = app(ReservationService::class)->lockWallet($user);
        app(ReservationService::class)->reserve($wallet, $generation, 1);
    });

    return $generation;
}

test('the same webhook event delivered twice at the same moment adds the credits once', function () {
    $payment = Payment::factory()->create(['credits' => 50, 'amount_cents' => 499]);

    $results = Concurrently::run([racedWebhook($payment, 'evt_same'), racedWebhook($payment, 'evt_same')]);

    expectNoStepFailed($results);
    expect(CreditTransaction::query()->where('type', CreditTransactionType::Purchase->value)->count())->toBe(1)
        ->and($payment->user->wallet()->value('balance'))->toBe(50)
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Paid);
    expectLedgerMatchesWallets();
});

test('completed and async_succeeded for one payment at the same moment add the credits once', function () {
    $payment = Payment::factory()->create(['credits' => 50, 'amount_cents' => 499]);

    $results = Concurrently::run([
        racedWebhook($payment, 'evt_completed'),
        racedWebhook($payment, 'evt_async', 'checkout.session.async_payment_succeeded'),
    ]);

    expectNoStepFailed($results);
    expect(CreditTransaction::query()->where('type', CreditTransactionType::Purchase->value)->count())->toBe(1)
        ->and($payment->user->wallet()->value('balance'))->toBe(50);
    expectLedgerMatchesWallets();
});

test('a paid webhook and the account deletion at the same moment leave the deleted account with 0 credits', function () {
    foreach (range(1, 3) as $round) {
        $payment = Payment::factory()->create(['credits' => 50, 'amount_cents' => 499]);
        $user = $payment->user;
        app(CreditLedger::class)->grant($user, 3);

        $results = Concurrently::run([
            racedWebhook($payment, "evt_{$round}"),
            fn () => app(DeleteAccount::class)->handle($user),
        ]);

        expectNoStepFailed($results);
        $payment->refresh();
        $forfeit = CreditTransaction::query()->where('user_id', $user->id)->where('type', CreditTransactionType::AccountDeletionForfeit->value)->sole();

        expect($user->fresh()->status)->toBe(UserStatus::Deleted)
            ->and($user->wallet()->first()->only(['balance', 'reserved']))->toBe(['balance' => 0, 'reserved' => 0])
            ->and($payment->status)->toBe(PaymentStatus::Paid)
            // Credited first and then forfeited with the rest, or recorded as paid without credits.
            ->and([$payment->credit_outcome, $forfeit->amount])->toBeIn([
                [CreditOutcome::Granted, -53],
                [CreditOutcome::NotGrantedAccountDeleted, -3],
            ]);
    }

    expectLedgerMatchesWallets();
});

test('two verifications of one email at the same moment grant the bonus once', function () {
    $user = User::factory()->unverified()->create();

    $results = Concurrently::run([
        fn () => app(VerifyEmailAddress::class)->handle($user) !== null,
        fn () => app(VerifyEmailAddress::class)->handle(User::query()->find($user->id)) !== null,
    ]);

    expectNoStepFailed($results);
    expect(CreditTransaction::query()->where('type', CreditTransactionType::SignupBonus->value)->count())->toBe(1)
        ->and($user->wallet()->value('balance'))->toBe(20)
        ->and(DB::table('bonus_email_hashes')->count())->toBe(1);
    expectLedgerMatchesWallets();
});

test('an account deletion and a confirmed cancel at the same moment do not deadlock', function () {
    foreach (range(1, 3) as $round) {
        $generation = deletableUserWithGeneration('streaming');

        $results = Concurrently::run([
            fn () => app(DeleteAccount::class)->handle($generation->user),
            fn () => app(GenerationLifecycle::class)->cancel($generation->id, true)->kind,
        ]);

        expectNoStepFailed($results);
        expect($generation->user->fresh()->status)->toBe(UserStatus::Deleted)
            ->and(Generation::query()->whereKey($generation->id)->exists())->toBeFalse()
            ->and($generation->user->wallet()->first()->only(['balance', 'reserved']))->toBe(['balance' => 0, 'reserved' => 0]);
    }

    expectLedgerMatchesWallets();
});

test('an account deletion and a running worker at the same moment save nothing and charge nothing', function () {
    $provider = AiProvider::factory()->create(['driver' => 'gemini', 'credentials' => ['api_key' => 'fake-key']]);
    $model = AiProviderModel::factory()->for($provider, 'provider')->withLimits()->create();
    config(['ai.gemini.models' => [$model->model_id => ['max_output_tokens' => 100, 'thinking_level' => null]]]);
    Http::preventStrayRequests();
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response(
        'data: '.json_encode(['candidates' => [['content' => ['parts' => [['text' => 'Hello']]], 'finishReason' => 'STOP']]])."\r\n\r\n",
    )]);

    foreach (range(1, 3) as $round) {
        $generation = deletableUserWithGeneration('queued', modelId: $model->id);

        $results = Concurrently::run([
            fn () => app(DeleteAccount::class)->handle($generation->user),
            fn () => app(RunGeneration::class)->run($generation->id)->reason,
        ]);

        expectNoStepFailed($results);
        // Only a generation that completed before the deletion took its locks is charged.
        $charges = $results[1]['value'] === 'completed' ? 1 : 0;

        expect($generation->user->fresh()->status)->toBe(UserStatus::Deleted)
            ->and(DB::table('contents')->where('user_id', $generation->user_id)->count())->toBe(0)
            ->and(CreditTransaction::query()->where('reference_id', $generation->id)->count())->toBe($charges)
            ->and($generation->user->wallet()->first()->only(['balance', 'reserved']))->toBe(['balance' => 0, 'reserved' => 0]);
    }

    expectLedgerMatchesWallets();
});
