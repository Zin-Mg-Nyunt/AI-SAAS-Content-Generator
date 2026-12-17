<?php

use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\Enums\CreditTransactionType;
use App\Domain\Billing\Enums\ReservationStatus;
use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Billing\ReservationService;
use App\Domain\Catalog\Models\SystemTone;
use App\Domain\Catalog\Models\Template;
use App\Domain\Content\Models\Content;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Enums\StreamEventType;
use App\Domain\Generation\GenerationEvents;
use App\Domain\Generation\GenerationLifecycle;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Run\RunGeneration;
use App\Domain\Generation\Run\WorkerStreamSink;
use App\Domain\Providers\Exceptions\StreamStopped;
use App\Domain\Providers\Models\AiProvider;
use App\Domain\Providers\Models\AiProviderModel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\Concurrently;

/*
 * Races between requests and workers (HLD C9 "Credit reservation and ledger", "Queue waiting and
 * duplicate execution"; D-026, D-028). Each step runs in its own process with its own database
 * connection, so the outcome depends on the real locks. Whichever step wins, the end state must be
 * one final status with the credit moved at most once.
 */

beforeEach(function () {
    $provider = AiProvider::factory()->create(['driver' => 'gemini', 'credentials' => ['api_key' => 'fake-key']]);
    $this->model = AiProviderModel::factory()->for($provider, 'provider')->withLimits()->create();
    config([
        'ai.gemini.models' => [$this->model->model_id => ['max_output_tokens' => 100, 'thinking_level' => null]],
        'generation.cancel_check_ms' => 0,
    ]);
    $this->calls = tempnam(sys_get_temp_dir(), 'gemini-calls-');
});

afterEach(fn () => @unlink($this->calls));

/** Answers every Gemini call with one finished text and counts the calls across processes. */
function fakeGeminiCountingCalls(): void
{
    $calls = test()->calls;
    $body = 'data: '.json_encode(['candidates' => [['content' => ['parts' => [['text' => 'Hello world']]], 'finishReason' => 'STOP']]])."\r\n\r\n";

    Http::preventStrayRequests();
    Http::fake(['generativelanguage.googleapis.com/*' => function () use ($calls, $body) {
        file_put_contents($calls, 'x', FILE_APPEND);

        return Http::response($body);
    }]);
}

function geminiCallCount(): int
{
    return strlen((string) file_get_contents(test()->calls));
}

/** A generation in `$state` of a user with 5 credits, 1 held for it, all committed. */
function racedGeneration(string $state = 'queued', array $attributes = []): Generation
{
    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, 5);
    $factory = Generation::factory()->for($user)->state(['provider_model_id' => test()->model->id, ...$attributes]);
    $generation = match ($state) {
        'processing' => $factory->processing()->create(),
        default => $factory->create(),
    };

    DB::transaction(function () use ($user, $generation) {
        [, $wallet] = app(ReservationService::class)->lockWallet($user);
        app(ReservationService::class)->reserve($wallet, $generation, 1);
    });

    return $generation;
}

/** Ledger total = balance and reserved = open reservations, for every wallet. */
function expectCreditsConsistent(): void
{
    test()->artisan('app:check-credit-consistency')->assertSuccessful();
}

function generationCharges(Generation $generation): int
{
    return CreditTransaction::query()->where('reference_id', $generation->id)->count();
}

test('two generate requests at the same moment start one generation; the other gets 409 before any credit is held', function (int $credits) {
    Queue::fake();
    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, $credits);
    $payload = fn () => [
        'template_id' => Template::factory()->create()->id,
        'prompt' => 'Parallel request',
        'tone_type' => 'system',
        'tone_id' => SystemTone::factory()->create()->id,
        'language' => 'en',
        'model_id' => $this->model->id,
        'output_length' => 'medium',
        'client_request_id' => (string) Str::uuid(),
    ];
    $first = $payload();
    $second = $payload();
    $post = fn (array $body) => function () use ($user, $body) {
        $response = test()->actingAs($user)->postJson(route('generations.store'), $body);

        return [$response->status(), $response->json('code')];
    };

    $results = Concurrently::run([$post($first), $post($second)]);

    $answers = collect($results)->pluck('value')->sortBy(0)->values()->all();
    expect($answers)->toBe([[202, null], [409, 'generation_active']])
        ->and(Generation::query()->count())->toBe(1)
        ->and($user->wallet()->first()->only(['balance', 'reserved']))->toBe(['balance' => $credits, 'reserved' => 1]);
    expectCreditsConsistent();
})->with(['one credit' => 1, 'enough credit' => 5]);

test('a cancel and the first text at the same moment: one wins, and the credit moves at most once', function (bool $acceptCharge) {
    foreach (range(1, 6) as $round) {
        $generation = racedGeneration('processing');
        $token = $generation->getAttribute('claim_token');

        [$accept, $cancel] = collect(Concurrently::run([
            function () use ($generation, $token) {
                try {
                    (new WorkerStreamSink($generation->id, $token, app(GenerationEvents::class)))->onText('Hello');

                    return 'accepted';
                } catch (StreamStopped) {
                    return 'stopped';
                }
            },
            function () use ($generation, $acceptCharge) {
                $outcome = app(GenerationLifecycle::class)->cancel($generation->id, $acceptCharge);

                return [$outcome->kind, $outcome->credit];
            },
        ]))->pluck('value')->all();

        $generation->refresh();
        $chunks = $generation->chunks()->where('type', StreamEventType::Chunk->value)->count();

        if ($accept === 'stopped') {
            // The cancel got the generation lock first: released, no text stored.
            expect($cancel)->toBe(['cancelled', 'released'], "round {$round}")
                ->and($generation->status)->toBe(GenerationStatus::Cancelled)
                ->and($chunks)->toBe(0)
                ->and($generation->reservation->status)->toBe(ReservationStatus::Released)
                ->and(generationCharges($generation))->toBe(0);
        } elseif ($acceptCharge) {
            // The text won: the confirmed cancel charges once.
            expect($cancel)->toBe(['cancelled', 'charged'], "round {$round}")
                ->and($generation->status)->toBe(GenerationStatus::Cancelled)
                ->and($chunks)->toBe(1)
                ->and(CreditTransaction::query()->where('reference_id', $generation->id)->sole()->type)->toBe(CreditTransactionType::GenerationCancelled);
        } else {
            // The text won: a cancel without accept_charge changes nothing.
            expect($cancel)->toBe(['output_started', null], "round {$round}")
                ->and($generation->status)->toBe(GenerationStatus::Streaming)
                ->and($chunks)->toBe(1)
                ->and($generation->reservation->status)->toBe(ReservationStatus::Reserved)
                ->and(generationCharges($generation))->toBe(0);
        }

        expect($generation->chunks()->where('type', StreamEventType::Cancelled->value)->count())
            ->toBe($generation->status === GenerationStatus::Cancelled ? 1 : 0);
    }

    expectCreditsConsistent();
})->with(['without accept_charge' => false, 'with accept_charge' => true]);

test('a cancel and a worker claim at the same moment end in one status with at most one call', function () {
    fakeGeminiCountingCalls();

    foreach (range(1, 4) as $round) {
        $generation = racedGeneration();
        file_put_contents($this->calls, '');

        $results = Concurrently::run([
            fn () => app(RunGeneration::class)->run($generation->id)->reason,
            fn () => app(GenerationLifecycle::class)->cancel($generation->id, false)->kind,
        ]);

        expect(collect($results)->pluck('ok')->all())->toBe([true, true], json_encode($results));
        $generation->refresh();

        expect(geminiCallCount())->toBeLessThanOrEqual(1)
            ->and($generation->status)->toBeIn([GenerationStatus::Cancelled, GenerationStatus::Completed])
            ->and($generation->getAttribute('active_user_id'))->toBeNull();

        if ($generation->status === GenerationStatus::Completed) {
            expect(generationCharges($generation))->toBe(1)
                ->and(Content::query()->where('generation_id', $generation->id)->count())->toBe(1);
        } else {
            expect(generationCharges($generation))->toBe(0)
                ->and($generation->reservation->status)->toBe(ReservationStatus::Released)
                ->and(Content::query()->where('generation_id', $generation->id)->count())->toBe(0);
        }
    }

    expectCreditsConsistent();
});

test('a cancel and Queue Wait Expiry at the same moment release the credit once', function () {
    $generation = racedGeneration(attributes: ['queued_at' => now()->subSeconds(301)]);

    [$expired, $cancel] = collect(Concurrently::run([
        fn () => app(GenerationLifecycle::class)->expire($generation->id),
        fn () => app(GenerationLifecycle::class)->cancel($generation->id, false)->kind,
    ]))->pluck('value')->all();

    $generation->refresh();
    expect([$expired, $cancel])->toBeIn([[true, 'already_ended'], [false, 'cancelled']])
        ->and($generation->status)->toBe($expired ? GenerationStatus::Expired : GenerationStatus::Cancelled)
        ->and($generation->reservation->status)->toBe(ReservationStatus::Released)
        ->and($generation->user->wallet->fresh()->only(['balance', 'reserved']))->toBe(['balance' => 5, 'reserved' => 0])
        ->and(generationCharges($generation))->toBe(0);
    expectCreditsConsistent();
});

test('two workers that receive the same job at the same moment make one call', function () {
    fakeGeminiCountingCalls();
    $generation = racedGeneration();

    $reasons = collect(Concurrently::run([
        fn () => app(RunGeneration::class)->run($generation->id)->reason,
        fn () => app(RunGeneration::class)->run($generation->id)->reason,
    ]))->pluck('value');

    // The loser lost the claim, found it taken, or waited for the model's only slot.
    expect(geminiCallCount())->toBe(1)
        ->and($reasons->filter(fn ($reason) => $reason === 'completed'))->toHaveCount(1)
        ->and($generation->fresh()->status)->toBe(GenerationStatus::Completed)
        ->and(generationCharges($generation))->toBe(1);
    expectCreditsConsistent();
});
