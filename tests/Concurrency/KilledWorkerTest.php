<?php

use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\Enums\ReservationStatus;
use App\Domain\Billing\ReservationService;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Run\RunGeneration;
use App\Domain\Providers\Models\AiProvider;
use App\Domain\Providers\Models\AiProviderModel;
use App\Domain\Providers\Models\ProviderLease;
use App\Models\User;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Support\Concurrently;

/*
 * A worker process killed in the middle of a run (HLD C9 "Queue waiting and duplicate execution",
 * F-01, F-02; C5.1). The worker really dies (SIGKILL), so nothing it would do afterwards happens.
 * The watchdog then fails the generation with the credit released, and a later delivery of the
 * same job never sends the call again.
 */

beforeEach(function () {
    $provider = AiProvider::factory()->create(['driver' => 'gemini', 'credentials' => ['api_key' => 'fake-key']]);
    $this->model = AiProviderModel::factory()->for($provider, 'provider')->withLimits()->create();
    config(['ai.gemini.models' => [$this->model->model_id => ['max_output_tokens' => 100, 'thinking_level' => null]]]);
    $this->calls = tempnam(sys_get_temp_dir(), 'gemini-calls-');

    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, 5);
    $this->generation = Generation::factory()->for($user)->create(['provider_model_id' => $this->model->id]);
    DB::transaction(function () use ($user) {
        [, $wallet] = app(ReservationService::class)->lockWallet($user);
        app(ReservationService::class)->reserve($wallet, $this->generation, 1);
    });
});

afterEach(fn () => @unlink($this->calls));

/** Gemini answers normally, but `$beforeAnswer` runs first; every call is counted across processes. */
function fakeGeminiThen(Closure $beforeAnswer): void
{
    $calls = test()->calls;

    Http::preventStrayRequests();
    Http::fake(['generativelanguage.googleapis.com/*' => function () use ($calls, $beforeAnswer) {
        file_put_contents($calls, 'x', FILE_APPEND);
        $beforeAnswer();

        return Http::response('data: '.json_encode(['candidates' => [['content' => ['parts' => [['text' => 'Hi']]], 'finishReason' => 'STOP']]])."\r\n\r\n");
    }]);
}

/** The watchdog runs once the dead worker's heartbeat is stale; then the job is delivered again. */
function watchdogThenRedeliver(Generation $generation): string
{
    test()->travel(61)->seconds();
    test()->artisan('app:generation-watchdog')->assertSuccessful();

    return app(RunGeneration::class)->run($generation->id)->reason;
}

test('a worker killed after the claim but before the call marker: Failed, credit released, no call ever', function () {
    fakeGeminiThen(fn () => null);
    $generationId = $this->generation->id;

    [$result] = Concurrently::run([function () use ($generationId) {
        Event::listen(TransactionCommitted::class, function () use ($generationId) {
            $row = Generation::query()->whereKey($generationId)->first(['status', 'provider_call_started_at']);

            if ($row->status === GenerationStatus::Processing && $row->provider_call_started_at === null) {
                Concurrently::killCurrentProcess();
            }
        });

        return app(RunGeneration::class)->run($generationId)->reason;
    }]);

    expect($result['ok'])->toBeFalse()
        ->and($this->generation->fresh()->status)->toBe(GenerationStatus::Processing)
        ->and($this->generation->fresh()->provider_call_started_at)->toBeNull();

    $redelivery = watchdogThenRedeliver($this->generation);
    $this->generation->refresh();

    expect($this->generation->status)->toBe(GenerationStatus::Failed)
        ->and($this->generation->getAttribute('failure_code'))->toBe('stopped')
        ->and($this->generation->reservation->status)->toBe(ReservationStatus::Released)
        ->and(ProviderLease::query()->count())->toBe(0)
        ->and($redelivery)->toBe('not_queued')
        ->and(strlen((string) file_get_contents($this->calls)))->toBe(0);
});

test('a worker killed after the call was sent: Failed, credit released, and the call is never resent', function () {
    fakeGeminiThen(fn () => Concurrently::killCurrentProcess());
    $generationId = $this->generation->id;

    [$result] = Concurrently::run([fn () => app(RunGeneration::class)->run($generationId)->reason]);

    expect($result['ok'])->toBeFalse()
        ->and($this->generation->fresh()->provider_call_started_at)->not->toBeNull();

    $redelivery = watchdogThenRedeliver($this->generation);
    $this->generation->refresh();

    expect($this->generation->status)->toBe(GenerationStatus::Failed)
        ->and($this->generation->reservation->status)->toBe(ReservationStatus::Released)
        ->and($this->generation->user->wallet->fresh()->only(['balance', 'reserved']))->toBe(['balance' => 5, 'reserved' => 0])
        ->and(ProviderLease::query()->count())->toBe(0)
        ->and($redelivery)->toBe('not_queued')
        ->and(strlen((string) file_get_contents($this->calls)))->toBe(1);
});
