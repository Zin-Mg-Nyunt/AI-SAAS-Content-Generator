<?php

use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\Enums\CreditTransactionType;
use App\Domain\Billing\Enums\ReservationStatus;
use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Billing\ReservationService;
use App\Domain\Content\Models\Content;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Enums\StreamEventType;
use App\Domain\Generation\GenerationEvents;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Models\GenerationStreamChunk;
use App\Domain\Generation\Run\WorkerStreamSink;
use App\Domain\Providers\Exceptions\StreamStopped;
use App\Domain\Providers\Models\AiProviderModel;
use App\Domain\Providers\Models\ProviderLease;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;

/** A generation in `$state` of a user with 5 credits, 1 of them held for it. */
function trackedGeneration(string $state = 'queued', array $attributes = []): Generation
{
    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, 5);
    $factory = Generation::factory()->for($user);
    $generation = match ($state) {
        'processing' => $factory->processing()->create($attributes),
        'streaming' => $factory->streaming()->create($attributes),
        default => $factory->create($attributes),
    };

    DB::transaction(function () use ($user, $generation) {
        [, $wallet] = app(ReservationService::class)->lockWallet($user);
        app(ReservationService::class)->reserve($wallet, $generation, 1);
    });

    return $generation;
}

test('status returns a few fields and never any text', function () {
    $generation = trackedGeneration('streaming', ['prompt' => 'Secret topic']);

    $this->actingAs($generation->user)->getJson(route('generations.status', $generation->id))
        ->assertOk()
        ->assertExactJson([
            'id' => $generation->id,
            'status' => 'streaming',
            'ended_at' => null,
            'replay_available' => true,
            'content_id' => null,
            'failure_code' => null,
            'failure_message' => null,
        ]);
});

test('status of a completed generation has its content id; replay ends 10 minutes after it ended', function () {
    $content = Content::factory()->create();
    $generation = $content->generation;

    $this->actingAs($generation->user)->getJson(route('generations.status', $generation->id))
        ->assertJson(['status' => 'completed', 'content_id' => $content->id, 'replay_available' => true]);

    $this->travel(11)->minutes();

    $this->actingAs($generation->user)->getJson(route('generations.status', $generation->id))
        ->assertJson(['replay_available' => false]);
});

test('every tracking endpoint is owner only: 404 for others, admins included', function (string $method, string $route) {
    $generation = trackedGeneration();
    $other = User::factory()->superAdmin()->create();

    $this->actingAs($other)->json($method, route($route, $generation->id))->assertNotFound();

    expect($generation->fresh()->status)->toBe(GenerationStatus::Queued);
})->with([
    ['GET', 'generations.status'],
    ['GET', 'generations.stream'],
    ['POST', 'generations.cancel'],
    ['POST', 'generations.acknowledge'],
]);

test('cancelling before output releases the credit, is acknowledged and repeatable', function (string $state) {
    $generation = trackedGeneration($state);

    $this->actingAs($generation->user)->postJson(route('generations.cancel', $generation->id))
        ->assertOk()->assertExactJson(['status' => 'cancelled', 'credit' => 'released']);
    $this->actingAs($generation->user)->postJson(route('generations.cancel', $generation->id))
        ->assertOk()->assertExactJson(['status' => 'cancelled', 'credit' => 'released']);

    $generation->refresh();

    expect($generation->status)->toBe(GenerationStatus::Cancelled)
        ->and($generation->active_user_id)->toBeNull()
        ->and($generation->ended_at)->not->toBeNull()
        ->and($generation->getAttribute('outcome_acknowledged_at'))->not->toBeNull()
        ->and($generation->reservation->status)->toBe(ReservationStatus::Released)
        ->and($generation->user->wallet->fresh()->only(['balance', 'reserved']))->toBe(['balance' => 5, 'reserved' => 0])
        ->and($generation->chunks()->pluck('type')->all())->toBe([StreamEventType::Cancelled]);
})->with(['queued', 'processing']);

test('after output started a cancel needs accept_charge, then charges once', function () {
    $generation = trackedGeneration('streaming');

    $this->actingAs($generation->user)->postJson(route('generations.cancel', $generation->id))
        ->assertStatus(409)->assertJson(['code' => 'output_started']);

    expect($generation->fresh()->status)->toBe(GenerationStatus::Streaming)
        ->and($generation->user->wallet->fresh()->reserved)->toBe(1);

    $this->actingAs($generation->user)->postJson(route('generations.cancel', $generation->id), ['accept_charge' => true])
        ->assertOk()->assertExactJson(['status' => 'cancelled', 'credit' => 'charged']);
    $this->actingAs($generation->user)->postJson(route('generations.cancel', $generation->id), ['accept_charge' => true])
        ->assertOk()->assertExactJson(['status' => 'cancelled', 'credit' => 'charged']);

    expect(CreditTransaction::query()->where('reference_id', $generation->id)->sole()->type)->toBe(CreditTransactionType::GenerationCancelled)
        ->and($generation->user->wallet->fresh()->only(['balance', 'reserved']))->toBe(['balance' => 4, 'reserved' => 0]);
});

test('cancelling an ended generation answers 409 already_ended with its status', function () {
    $content = Content::factory()->create();

    $this->actingAs($content->generation->user)->postJson(route('generations.cancel', $content->generation_id), ['accept_charge' => true])
        ->assertStatus(409)
        ->assertJson(['code' => 'already_ended', 'status' => 'completed']);
});

test('acknowledge answers first: true exactly once, and only for an ended generation', function () {
    $active = trackedGeneration();
    $ended = Generation::factory()->ended(GenerationStatus::Failed)->create();

    $this->actingAs($active->user)->postJson(route('generations.acknowledge', $active->id))->assertExactJson(['first' => false]);
    $this->actingAs($ended->user)->postJson(route('generations.acknowledge', $ended->id))->assertExactJson(['first' => true]);
    $this->actingAs($ended->user)->postJson(route('generations.acknowledge', $ended->id))->assertExactJson(['first' => false]);
});

test('tracking requests use their own limit of 120 a minute, not the 6/min generation limit', function () {
    $generation = trackedGeneration();

    foreach (range(1, 120) as $ignored) {
        $this->actingAs($generation->user)->getJson(route('generations.status', $generation->id))->assertOk();
    }

    $this->actingAs($generation->user)->getJson(route('generations.status', $generation->id))->assertTooManyRequests();
});

test('the watchdog fails generations without a heartbeat, frees their lease and expires lost queued ones', function () {
    $stale = trackedGeneration('streaming', ['heartbeat_at' => now()->subSeconds(61)]);
    ProviderLease::query()->create(['provider_model_id' => AiProviderModel::factory()->create()->id, 'generation_id' => $stale->id, 'expires_at' => now()->addMinute()]);
    $alive = trackedGeneration('processing', ['heartbeat_at' => now()->subSeconds(30)]);
    $lost = trackedGeneration('queued', ['queued_at' => now()->subSeconds(301)]);
    $waiting = trackedGeneration('queued', ['queued_at' => now()->subSeconds(100)]);

    $this->artisan('app:generation-watchdog')->assertSuccessful();

    expect($stale->fresh()->status)->toBe(GenerationStatus::Failed)
        ->and($stale->fresh()->getAttribute('failure_code'))->toBe('interrupted')
        ->and($stale->reservation->fresh()->status)->toBe(ReservationStatus::Released)
        ->and($stale->chunks()->pluck('type')->all())->toBe([StreamEventType::Error])
        ->and(ProviderLease::query()->count())->toBe(0)
        ->and($alive->fresh()->status)->toBe(GenerationStatus::Processing)
        ->and($lost->fresh()->status)->toBe(GenerationStatus::Expired)
        ->and($lost->reservation->fresh()->status)->toBe(ReservationStatus::Released)
        ->and($waiting->fresh()->status)->toBe(GenerationStatus::Queued);
});

test('a stale worker cannot write after the watchdog failed its generation', function () {
    $generation = trackedGeneration('streaming', ['heartbeat_at' => now()->subSeconds(61)]);
    $sink = new WorkerStreamSink($generation->id, $generation->getAttribute('claim_token'), app(GenerationEvents::class));

    $this->artisan('app:generation-watchdog');

    expect(fn () => $sink->onText('late text'))->toThrow(StreamStopped::class)
        ->and($generation->chunks()->where('type', 'chunk')->count())->toBe(0);
});

test('the purge deletes stream events only after the replay window', function () {
    $old = Generation::factory()->ended(GenerationStatus::Failed)->create(['ended_at' => now()->subMinutes(11)]);
    $recent = Generation::factory()->ended(GenerationStatus::Failed)->create(['ended_at' => now()->subMinutes(5)]);
    $active = Generation::factory()->streaming()->create();

    foreach ([$old, $recent, $active] as $generation) {
        $generation->chunks()->create(['seq' => 1, 'type' => StreamEventType::Chunk, 'payload' => 'x']);
    }

    $this->artisan('app:purge-stream-events')->assertSuccessful();

    expect(GenerationStreamChunk::query()->pluck('generation_id')->sort()->values()->all())
        ->toBe(collect([$recent->id, $active->id])->sort()->values()->all())
        ->and($old->fresh()->status)->toBe(GenerationStatus::Failed);
});

test('the purge only looks back a bounded time', function () {
    $justEnded = Generation::factory()->ended(GenerationStatus::Failed)->create(['ended_at' => now()->subMinutes(15)]);
    $ancient = Generation::factory()->ended(GenerationStatus::Failed)->create(['ended_at' => now()->subDays(2)]);

    foreach ([$justEnded, $ancient] as $generation) {
        $generation->chunks()->create(['seq' => 1, 'type' => StreamEventType::Chunk, 'payload' => 'x']);
    }

    $this->artisan('app:purge-stream-events')->assertSuccessful();

    expect(GenerationStreamChunk::query()->pluck('generation_id')->all())->toBe([$ancient->id]);
});

test('the watchdog runs every 30 seconds and the purge every 10 minutes', function () {
    $events = collect(app(Schedule::class)->events())->mapWithKeys(fn ($event) => [$event->command => $event->expression]);

    expect($events->first(fn ($expression, $command) => str_contains($command, 'app:generation-watchdog')))->toBe('* * * * *')
        ->and($events->first(fn ($expression, $command) => str_contains($command, 'app:purge-stream-events')))->toBe('*/10 * * * *');
});
