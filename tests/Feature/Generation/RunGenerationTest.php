<?php

use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\Enums\CreditTransactionType;
use App\Domain\Billing\Enums\ReservationStatus;
use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Billing\ReservationService;
use App\Domain\Content\Models\Content;
use App\Domain\Generation\Enums\AttemptOutcome;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\GenerationEvents;
use App\Domain\Generation\GenerationLifecycle;
use App\Domain\Generation\Jobs\ProcessGeneration;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Models\GenerationAttempt;
use App\Domain\Generation\Run\RunGeneration;
use App\Domain\Identity\Actions\DeleteAccount;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Providers\Enums\HealthStatus;
use App\Domain\Providers\Exceptions\FirstTokenTimeout;
use App\Domain\Providers\Models\AiProviderModel;
use App\Domain\Providers\Models\ProviderHealthState;
use App\Domain\Providers\Models\ProviderLease;
use App\Domain\Providers\ProviderSlots;
use App\Models\User;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Response as PsrResponse;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** @param list<array{0: string, 1?: string|null}> $parts text and optional finish reason per event */
function geminiSse(array $parts, ?array $usage = ['promptTokenCount' => 20, 'candidatesTokenCount' => 10]): string
{
    $out = '';

    foreach ($parts as $index => [$text, $finish]) {
        $event = ['candidates' => [array_filter(['content' => ['parts' => [['text' => $text]]], 'finishReason' => $finish])]];

        if ($index === array_key_last($parts) && $usage !== null) {
            $event['usageMetadata'] = $usage;
        }

        $out .= 'data: '.json_encode($event)."\r\n\r\n";
    }

    return $out;
}

/** A response body that runs `$beforeRead` before handing out each chunk ('' = a read that waited). */
function geminiScripted(array $chunks, Closure $beforeRead): void
{
    Http::fake(fn () => Create::promiseFor(new PsrResponse(200, [], FnStream::decorate(Utils::streamFor(''), [
        'eof' => function () use (&$chunks) {
            return $chunks === [];
        },
        'read' => function () use (&$chunks, $beforeRead) {
            $beforeRead(count($chunks));

            return array_shift($chunks) ?? '';
        },
        'close' => fn () => null,
    ]))));
}

/** A queued generation of a user with `$credits`, its credit held like POST /generations does. */
function queuedRun(int $credits = 5, array $attributes = []): Generation
{
    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, $credits);
    $generation = Generation::factory()->for($user)->create(['provider_model_id' => test()->model->id, ...$attributes]);

    DB::transaction(function () use ($user, $generation) {
        [, $wallet] = app(ReservationService::class)->lockWallet($user);
        app(ReservationService::class)->reserve($wallet, $generation, 1);
    });

    return $generation;
}

/** @return list<array{string, string|null}> */
function storedEvents(Generation $generation): array
{
    return $generation->chunks()->orderBy('seq')->get()->map(fn ($event) => [$event->type->value, $event->payload])->all();
}

beforeEach(function () {
    $this->model = AiProviderModel::factory()->withLimits()->create();
    config([
        'ai.gemini.models' => [$this->model->model_id => ['max_output_tokens' => 100, 'thinking_level' => null]],
        'generation.cancel_check_ms' => 0,
    ]);
});

test('a normal run completes: content saved, credit charged once, events stored, slot freed', function () {
    $generation = queuedRun();
    Http::fake(['*' => Http::response(geminiSse([['# Title', null], ["\n\nHello **world**", 'STOP']]))]);

    $outcome = app(RunGeneration::class)->run($generation->id);
    $generation->refresh();
    $content = Content::query()->sole();

    expect($outcome->releaseAfterSeconds)->toBeNull()
        ->and($generation->status)->toBe(GenerationStatus::Completed)
        ->and($generation->active_user_id)->toBeNull()
        ->and($generation->ended_at)->not->toBeNull()
        ->and($generation->getAttribute('provider_call_started_at'))->not->toBeNull()
        ->and($generation->getAttribute('model_id'))->toBe($this->model->model_id)
        ->and($generation->getAttribute('finish_reason'))->toBe('STOP')
        ->and($content->content_text)->toBe("Title\n\nHello world")
        ->and($content->content_html)->toBe("<h1>Title</h1>\n<p>Hello <strong>world</strong></p>")
        ->and($content->title)->toBe($generation->getAttribute('prompt'))
        ->and($content->template_snapshot)->not->toHaveKey('system_prompt')
        ->and($generation->reservation->status)->toBe(ReservationStatus::Finalized)
        ->and($generation->user->wallet->fresh()->only(['balance', 'reserved']))->toBe(['balance' => 4, 'reserved' => 0])
        ->and(CreditTransaction::query()->where('reference_id', $generation->id)->sole()->type)->toBe(CreditTransactionType::Generation)
        ->and(collect(storedEvents($generation))->pluck(0)->all())->toBe(['chunk', 'chunk', 'done'])
        ->and(json_decode(storedEvents($generation)[2][1], true))->toBe(['content_id' => $content->id])
        ->and(ProviderLease::query()->count())->toBe(0);

    $attempt = GenerationAttempt::query()->sole();
    expect($attempt->outcome)->toBe(AttemptOutcome::Completed)
        ->and($attempt->input_tokens)->toBe(20)
        ->and($attempt->output_tokens)->toBe(10);

    Http::assertSentCount(1);
});

test('the prompt sent is built from the snapshot and the topic is the user message', function () {
    $generation = queuedRun(attributes: ['prompt' => 'What is a React component?']);
    Http::fake(['*' => Http::response(geminiSse([['Hi', 'STOP']]))]);

    app(RunGeneration::class)->run($generation->id);

    Http::assertSent(fn ($request) => str_contains($request->data()['systemInstruction']['parts'][0]['text'], 'Write a blog article.')
        && $request->data()['contents'][0]['parts'][0]['text'] === 'What is a React component?'
        && $request->data()['generationConfig']['maxOutputTokens'] === 100);
});

test('raw HTML in the output is stripped from the saved HTML', function () {
    $generation = queuedRun();
    Http::fake(['*' => Http::response(geminiSse([['Safe <script>alert(1)</script> [x](javascript:alert(1))', 'STOP']]))]);

    app(RunGeneration::class)->run($generation->id);

    expect(Content::query()->sole()->content_html)->not->toContain('<script')->not->toContain('javascript:');
});

test('MAX_TOKENS with text is Incomplete: shown, not saved, credit released', function () {
    $generation = queuedRun();
    Http::fake(['*' => Http::response(geminiSse([['Cut off', 'MAX_TOKENS']]))]);

    app(RunGeneration::class)->run($generation->id);
    $generation->refresh();

    expect($generation->status)->toBe(GenerationStatus::Incomplete)
        ->and(Content::query()->count())->toBe(0)
        ->and($generation->reservation->status)->toBe(ReservationStatus::Released)
        ->and($generation->user->wallet->fresh()->only(['balance', 'reserved']))->toBe(['balance' => 5, 'reserved' => 0])
        ->and(storedEvents($generation))->toBe([['chunk', 'Cut off'], ['incomplete', '{"reason":"max_tokens"}']])
        ->and(GenerationAttempt::query()->sole()->outcome)->toBe(AttemptOutcome::Incomplete);
});

test('failures are Failed with the code of their real reason and the credit released', function (Closure $fake, string $code) {
    $generation = queuedRun();
    $fake();

    app(RunGeneration::class)->run($generation->id);
    $generation->refresh();

    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->getAttribute('failure_code'))->toBe($code)
        ->and($generation->active_user_id)->toBeNull()
        ->and($generation->reservation->status)->toBe(ReservationStatus::Released)
        ->and(CreditTransaction::query()->where('reference_id', $generation->id)->exists())->toBeFalse()
        ->and(collect(storedEvents($generation))->last())->toBe(['error', json_encode(GenerationEvents::errorPayload($code), JSON_UNESCAPED_UNICODE)])
        ->and(GenerationAttempt::query()->sole()->outcome)->toBe(AttemptOutcome::Failed);

    // The fake doesn't record a request that never got an answer.
    if (! in_array($code, ['timeout', 'unreachable'], true)) {
        Http::assertSentCount(1);
    }
})->with([
    'blocked' => [fn () => Http::fake(['*' => Http::response(geminiSse([['', 'SAFETY']]))]), 'blocked'],
    'empty output' => [fn () => Http::fake(['*' => Http::response(geminiSse([['', 'STOP']]))]), 'empty_output'],
    'max tokens without text' => [fn () => Http::fake(['*' => Http::response(geminiSse([['', 'MAX_TOKENS']]))]), 'empty_output'],
    'server error' => [fn () => Http::fake(['*' => Http::response(['error' => ['code' => 500]], 500)]), 'provider_error'],
    'overloaded' => [fn () => Http::fake(['*' => Http::response(['error' => ['code' => 503]], 503)]), 'provider_busy'],
    'overloaded after text' => [fn () => Http::fake(['*' => Http::response(geminiSse([['Half', null]], null).'data: {"error":{"code":503}}'."\n\n")]), 'provider_busy'],
    'bad key' => [fn () => Http::fake(['*' => Http::response(['error' => ['code' => 403]], 403)]), 'model_unavailable'],
    'refused request' => [fn () => Http::fake(['*' => Http::response(['error' => ['code' => 400]], 400)]), 'request_rejected'],
    'daily quota' => [fn () => Http::fake(['*' => Http::response(['error' => ['code' => 'quota_exceeded']], 429)]), 'daily_quota'],
    'slow to start' => [fn () => Http::fake(fn () => throw new FirstTokenTimeout), 'timeout'],
    'no connection' => [fn () => Http::fake(fn () => throw new ConnectionException('Could not connect')), 'unreachable'],
    'rate limited' => [fn () => Http::fake(['*' => Http::response(['error' => ['code' => 429]], 429)]), 'rate_limited'],
    'interrupted after text' => [fn () => Http::fake(['*' => Http::response(geminiSse([['Half', null]], null))]), 'interrupted'],
    'unknown finish reason' => [fn () => Http::fake(['*' => Http::response(geminiSse([['x', 'OTHER']]))]), 'malformed'],
]);

test('the provider\'s own words reach the log, and the user only when the model is busy', function (int $status, string $text, ?string $logged, bool $shown) {
    $generation = queuedRun(attributes: ['prompt' => 'My secret topic']);
    Http::fake(['*' => Http::response(['error' => ['code' => $status, 'message' => $text]], $status)]);
    Log::spy();

    app(RunGeneration::class)->run($generation->id);

    $message = json_decode(collect(storedEvents($generation))->last()[1], true)['message'];
    expect(str_contains($message, 'The AI service said'))->toBe($shown)
        ->and(strtolower($message))->not->toContain('technical');

    Log::shouldHaveReceived('log')->once()->withArgs(fn (string $level, string $line, array $context): bool => $level === ($status === 400 ? 'error' : 'warning')
        && str_ends_with($line, $logged === null ? 'request_rejected' : "Provider: {$logged}")
        && $context['generation_id'] === $generation->id
        && $context['http_status'] === $status);
})->with([
    'busy' => [503, 'This model is currently experiencing high demand.', 'This model is currently experiencing high demand.', true],
    'quota' => [429, "You exceeded your current quota.\nLimit: 20", 'You exceeded your current quota.', false],
    'key is masked' => [403, 'Consumer api_key:AIzaSyA1234567890abcdefgh has been suspended', 'Consumer api_key:[id] has been suspended', false],
    'a refused request can echo the topic' => [400, 'Invalid text: My secret topic', null, false],
]);

test('a blocked request is not logged as an error', function () {
    $generation = queuedRun();
    Http::fake(['*' => Http::response(geminiSse([['', 'SAFETY']]))]);
    Log::spy();

    app(RunGeneration::class)->run($generation->id);

    Log::shouldNotHaveReceived('log');
});

test('a provider failure updates model health; a 429 cools the model down', function () {
    $generation = queuedRun();
    Http::fake(['*' => Http::response(['error' => ['code' => 429]], 429)]);

    app(RunGeneration::class)->run($generation->id);

    expect(ProviderHealthState::query()->find($this->model->id)->status)->toBe(HealthStatus::CoolingDown);
});

test('a delivery for a generation that is not queued never calls the provider', function (Closure $state) {
    $generation = queuedRun();
    $state($generation);
    Http::fake();

    expect(app(RunGeneration::class)->run($generation->id)->releaseAfterSeconds)->toBeNull();

    Http::assertNothingSent();
})->with([
    'cancelled' => [fn (Generation $generation) => app(GenerationLifecycle::class)->cancel($generation->id, false)],
    'already claimed' => [fn (Generation $generation) => $generation->forceFill(['status' => GenerationStatus::Processing, 'claim_token' => 'other'])->save()],
    'deleted' => [fn (Generation $generation) => $generation->delete()],
]);

test('a second delivery after the run never sends a second call', function () {
    $generation = queuedRun();
    Http::fake(['*' => Http::response(geminiSse([['Hi', 'STOP']]))]);

    app(RunGeneration::class)->run($generation->id);
    app(RunGeneration::class)->run($generation->id);

    Http::assertSentCount(1);
});

test('a generation queued longer than the expiry becomes Expired with no call', function () {
    $generation = queuedRun(attributes: ['queued_at' => now()->subSeconds(301)]);
    Http::fake();

    app(RunGeneration::class)->run($generation->id);
    $generation->refresh();

    expect($generation->status)->toBe(GenerationStatus::Expired)
        ->and($generation->getAttribute('failure_code'))->toBe('expired')
        ->and($generation->reservation->status)->toBe(ReservationStatus::Released)
        ->and($generation->chunks()->count())->toBe(0);
    Http::assertNothingSent();
});

test('the job waits when an older generation is queued, the model is missing, unconfigured or busy', function (Closure $setup, string $reason) {
    $generation = queuedRun();
    $setup($generation, $this->model);
    Http::fake();

    $outcome = app(RunGeneration::class)->run($generation->id);

    expect($outcome->releaseAfterSeconds)->toBe(2)
        ->and($outcome->reason)->toBe($reason)
        ->and($generation->fresh()->status)->toBe(GenerationStatus::Queued)
        ->and($generation->fresh()->reservation->status)->toBe(ReservationStatus::Reserved);
    Http::assertNothingSent();
})->with([
    'older queued' => [fn () => queuedRun(attributes: ['queued_at' => now()->subSecond()]), 'older_waiting'],
    'model turned off' => [fn ($generation, $model) => $model->update(['is_enabled' => false]), 'disabled'],
    'no model' => [fn ($generation) => $generation->update(['provider_model_id' => null]), 'no_model'],
    'no api key' => [fn ($generation, $model) => $model->provider->update(['credentials' => null]), 'not_configured'],
    'limits not set' => [fn ($generation, $model) => $model->update(['rpm_limit' => null]), 'limits_not_set'],
    'rpm reached' => [fn ($generation, $model) => $model->update(['rpm_limit' => 1, 'max_concurrency' => 5]) && app(ProviderSlots::class)->acquire($model, 'user', null, 1), 'rpm'],
]);

test('the oldest generation goes first across users', function () {
    $older = queuedRun(attributes: ['queued_at' => now()->subSeconds(5)]);
    $newer = queuedRun();
    Http::fake(fn () => Http::response(geminiSse([['Hi', 'STOP']])));

    expect(app(RunGeneration::class)->run($newer->id)->reason)->toBe('older_waiting');

    app(RunGeneration::class)->run($older->id);

    expect(app(RunGeneration::class)->run($newer->id)->reason)->toBe('completed');
});

test('a cancel while waiting for the first token stops the call, stores nothing and releases the credit', function () {
    $generation = queuedRun();
    geminiScripted(['', '', ''], function (int $left) use ($generation) {
        if ($left === 3) {
            app(GenerationLifecycle::class)->cancel($generation->id, false);
        }
    });

    app(RunGeneration::class)->run($generation->id);
    $generation->refresh();

    expect($generation->status)->toBe(GenerationStatus::Cancelled)
        ->and($generation->reservation->status)->toBe(ReservationStatus::Released)
        ->and(storedEvents($generation))->toBe([['cancelled', '{"credit":"released"}']])
        ->and(GenerationAttempt::query()->sole()->outcome)->toBe(AttemptOutcome::Cancelled)
        ->and(ProviderLease::query()->count())->toBe(0);
});

test('after output was accepted, a cancel needs confirmation; a confirmed cancel charges once and stops the stream', function () {
    $generation = queuedRun();
    $answers = [];
    geminiScripted([geminiSse([['Hello', null]], null), geminiSse([[' more', 'STOP']])], function (int $left) use ($generation, &$answers) {
        if ($left === 1) {
            $answers[] = app(GenerationLifecycle::class)->cancel($generation->id, false)->kind;
            $answers[] = app(GenerationLifecycle::class)->cancel($generation->id, true)->credit;
        }
    });

    app(RunGeneration::class)->run($generation->id);
    $generation->refresh();

    expect($answers)->toBe(['output_started', 'charged'])
        ->and($generation->status)->toBe(GenerationStatus::Cancelled)
        ->and(storedEvents($generation))->toBe([['chunk', 'Hello'], ['cancelled', '{"credit":"charged"}']])
        ->and(Content::query()->count())->toBe(0)
        ->and(CreditTransaction::query()->where('reference_id', $generation->id)->sole()->type)->toBe(CreditTransactionType::GenerationCancelled)
        ->and($generation->user->wallet->fresh()->only(['balance', 'reserved']))->toBe(['balance' => 4, 'reserved' => 0])
        ->and(GenerationAttempt::query()->sole()->outcome)->toBe(AttemptOutcome::Cancelled);
});

test('the job releases itself while waiting and expires a queued generation when it finally fails', function () {
    $older = queuedRun(attributes: ['queued_at' => now()->subSecond()]);
    $generation = queuedRun();

    $job = (new ProcessGeneration($generation->id))->withFakeQueueInteractions();
    $job->handle(app(RunGeneration::class));
    $job->assertReleased(2);

    expect($job->queue)->toBe('generations')
        ->and($job->timeout)->toBe(170)
        ->and($job->retryUntil()->timestamp)->toBe(now()->addSeconds(330)->timestamp);

    $job->failed(new RuntimeException('retry deadline'));

    expect($generation->fresh()->status)->toBe(GenerationStatus::Expired)
        ->and($older->fresh()->status)->toBe(GenerationStatus::Queued);
});

test('a failed job leaves a generation whose call may have started to the watchdog', function () {
    $generation = Generation::factory()->processing()->create();

    (new ProcessGeneration($generation->id))->failed(new RuntimeException('crash'));

    expect($generation->fresh()->status)->toBe(GenerationStatus::Processing);
});

test('the saved HTML goes through the generated-content policy: tables and H4 kept, links made safe', function () {
    $generation = queuedRun();
    Http::fake(['*' => Http::response(geminiSse([["#### Plan\n\n| A | B |\n| - | - |\n| 1 | 2 |\n\n[site](https://example.com) <img src=x onerror=alert(1)>", 'STOP']]))]);

    app(RunGeneration::class)->run($generation->id);

    expect(Content::query()->sole()->content_html)
        ->toContain('<h4>Plan</h4>')
        ->toContain('<td>1</td>')
        ->toContain('<a href="https://example.com" rel="noopener noreferrer" target="_blank">site</a>')
        ->not->toContain('<img')->not->toContain('onerror');
});

test('a job released 100 times while it waits still runs once a slot frees, with exactly one call', function () {
    $blocker = queuedRun(attributes: ['queued_at' => now()->subSecond()]);
    $generation = queuedRun();
    Http::preventStrayRequests();
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response(geminiSse([['Hi', 'STOP']]))]);
    ProcessGeneration::dispatch($generation->id)->onConnection('database');
    $work = fn () => $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'generations', '--once' => true, '--tries' => 1, '--memory' => 4096])->assertSuccessful();

    foreach (range(1, 100) as $release) {
        $work();
        $this->travel(2)->seconds();
    }

    expect(DB::table('jobs')->value('attempts'))->toBe(100)
        ->and($generation->fresh()->status)->toBe(GenerationStatus::Queued);
    Http::assertNothingSent();

    $blocker->forceFill(['status' => GenerationStatus::Cancelled, 'active_user_id' => null, 'ended_at' => now()])->save();
    $work();

    expect($generation->fresh()->status)->toBe(GenerationStatus::Completed)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
    Http::assertSentCount(1);
});

test('the worker survives a cancel and runs the next job', function () {
    $cancelled = queuedRun();
    $next = queuedRun(attributes: ['queued_at' => now()->addSecond()]);
    $calls = 0;
    Http::preventStrayRequests();
    Http::fake(['generativelanguage.googleapis.com/*' => function () use (&$calls, $cancelled) {
        if (++$calls > 1) {
            return Http::response(geminiSse([['Next one', 'STOP']]));
        }

        $chunks = [geminiSse([['Hello', null]], null), geminiSse([[' more', 'STOP']])];

        return Create::promiseFor(new PsrResponse(200, [], FnStream::decorate(Utils::streamFor(''), [
            'eof' => function () use (&$chunks) {
                return $chunks === [];
            },
            'read' => function () use (&$chunks, $cancelled) {
                if (count($chunks) === 1) {
                    app(GenerationLifecycle::class)->cancel($cancelled->id, true);
                }

                return array_shift($chunks) ?? '';
            },
            'close' => fn () => null,
        ])));
    }]);
    ProcessGeneration::dispatch($cancelled->id)->onConnection('database');
    ProcessGeneration::dispatch($next->id)->onConnection('database');

    $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'generations', '--stop-when-empty' => true, '--tries' => 1, '--memory' => 4096])->assertSuccessful();

    expect($cancelled->fresh()->status)->toBe(GenerationStatus::Cancelled)
        ->and($next->fresh()->status)->toBe(GenerationStatus::Completed)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and($calls)->toBe(2);
});

test('an account deleted while its generation runs stops the worker, saves nothing and charges nothing', function (array $chunks, int $deleteWhenLeft) {
    $generation = queuedRun();
    $user = $generation->user;
    geminiScripted($chunks, function (int $left) use ($user, $deleteWhenLeft) {
        if ($left === $deleteWhenLeft) {
            app(DeleteAccount::class)->handle($user);
        }
    });

    $outcome = app(RunGeneration::class)->run($generation->id);

    expect($outcome->reason)->toBe('stopped')
        ->and($user->fresh()->status)->toBe(UserStatus::Deleted)
        ->and(Generation::query()->whereKey($generation->id)->exists())->toBeFalse()
        ->and(Content::query()->count())->toBe(0)
        ->and(CreditTransaction::query()->where('reference_id', $generation->id)->exists())->toBeFalse()
        ->and(CreditTransaction::query()->where('user_id', $user->id)->pluck('amount')->all())->toBe([5, -5])
        ->and($user->wallet->fresh()->only(['balance', 'reserved']))->toBe(['balance' => 0, 'reserved' => 0])
        ->and(ProviderLease::query()->count())->toBe(0);
    Http::assertSentCount(1);
})->with([
    'while streaming' => [[geminiSse([['Hello', null]], null), geminiSse([[' more', 'STOP']])], 1],
    'before the first text' => [['', '', geminiSse([['Hello', 'STOP']])], 3],
]);
