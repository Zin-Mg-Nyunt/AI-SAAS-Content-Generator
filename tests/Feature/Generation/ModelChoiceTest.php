<?php

use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\ReservationService;
use App\Domain\Catalog\Models\SystemTone;
use App\Domain\Catalog\Models\Template;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Run\RunGeneration;
use App\Domain\Providers\Enums\HealthStatus;
use App\Domain\Providers\Models\AiProvider;
use App\Domain\Providers\Models\AiProviderModel;
use App\Domain\Providers\Models\ProviderHealthState;
use App\Domain\Providers\ProviderSlots;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/* Users choose the AI model (D-069). */

beforeEach(function () {
    Queue::fake();
    config(['ai.gemini.models' => [
        'model-main' => ['max_output_tokens' => 1024],
        'model-other' => ['max_output_tokens' => 1024],
    ]]);
    $provider = AiProvider::factory()->create(['driver' => 'gemini', 'credentials' => ['api_key' => 'fake-key']]);
    $this->main = AiProviderModel::factory()->for($provider, 'provider')->withLimits()->create(['model_id' => 'model-main']);
    $this->other = AiProviderModel::factory()->for($provider, 'provider')->withLimits()
        ->create(['model_id' => 'model-other', 'user_description' => 'Fast']);
    $this->user = User::factory()->create();
    app(CreditLedger::class)->grant($this->user, 5);
});

function coolDown(AiProviderModel $model, int $seconds = 60): void
{
    ProviderHealthState::query()->updateOrCreate(['provider_model_id' => $model->id], [
        'status' => HealthStatus::CoolingDown, 'consecutive_failures' => 3, 'cooldown_until' => now()->addSeconds($seconds),
    ]);
}

function chooseModel(?int $modelId, string $language = 'en'): TestResponse
{
    return test()->actingAs(test()->user)->postJson(route('generations.store'), [
        'template_id' => Template::factory()->create()->id,
        'prompt' => 'A blue mug',
        'tone_type' => 'system',
        'tone_id' => SystemTone::factory()->create()->id,
        'language' => $language,
        'model_id' => $modelId,
        'output_length' => 'medium',
        'client_request_id' => (string) Str::uuid(),
    ]);
}

function queuedOn(AiProviderModel $model, int $secondsAgo = 0): Generation
{
    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, 5);
    $generation = Generation::factory()->for($user)->create(['provider_model_id' => $model->id, 'queued_at' => now()->subSeconds($secondsAgo)]);

    DB::transaction(function () use ($user, $generation) {
        [, $wallet] = app(ReservationService::class)->lockWallet($user);
        app(ReservationService::class)->reserve($wallet, $generation, 1);
    });

    return $generation;
}

function fakeGemini(): void
{
    $event = ['candidates' => [['content' => ['parts' => [['text' => 'Hi']]], 'finishReason' => 'STOP']], 'usageMetadata' => ['promptTokenCount' => 5, 'candidatesTokenCount' => 2]];
    Http::fake(fn () => Http::response('data: '.json_encode($event)."\r\n\r\n"));
}

it('offers every model that is on, and nothing internal', function () {
    $this->actingAs($this->user)->get(route('generate'))->assertInertia(fn (Assert $page) => $page
        ->where('options.models', [
            ['id' => $this->main->id, 'name' => 'model-main', 'description' => null, 'languages' => ['en', 'my'], 'unavailable' => null],
            ['id' => $this->other->id, 'name' => 'model-other', 'description' => 'Fast', 'languages' => ['en', 'my'], 'unavailable' => null],
        ]));
});

it('hides a model that is off or could not run', function (Closure $change) {
    $change($this->other);

    $this->actingAs($this->user)->get(route('generate'))->assertInertia(fn (Assert $page) => $page->has('options.models', 1));
    chooseModel($this->other->id)->assertJsonValidationErrorFor('model_id');

    expect(Generation::query()->count())->toBe(0)
        ->and($this->user->wallet->fresh()->reserved)->toBe(0);
})->with([
    'switched off' => [fn (AiProviderModel $model) => $model->update(['is_enabled' => false])],
    'limits missing' => [fn (AiProviderModel $model) => $model->update(['rpd_limit' => null])],
    'not in config' => [fn () => config(['ai.gemini.models' => ['model-main' => ['max_output_tokens' => 1024]]])],
]);

it('shows a cooling down or used up model as unavailable and refuses it before reserving credit', function (Closure $change, string $reason) {
    $change($this->other);

    $this->actingAs($this->user)->get(route('generate'))->assertInertia(fn (Assert $page) => $page->where('options.models.1.unavailable', $reason));
    chooseModel($this->other->id)->assertJsonValidationErrorFor('model_id');

    expect($this->user->wallet->fresh()->reserved)->toBe(0);
})->with([
    'cooling down' => [fn (AiProviderModel $model) => coolDown($model), 'cooldown'],
    'daily quota' => [function (AiProviderModel $model) {
        $model->update(['rpd_limit' => 1]);
        app(ProviderSlots::class)->acquire($model, ProviderSlots::PURPOSE_USER, null, 1);
    }, 'quota'],
]);

it('can be chosen again once its cooldown is over', function () {
    coolDown($this->other, -1);

    chooseModel($this->other->id)->assertStatus(202);
});

it('refuses a model without the chosen language', function () {
    $this->other->update(['languages' => ['en']]);

    chooseModel($this->other->id, 'my')->assertJsonValidationErrorFor('model_id');
    chooseModel($this->other->id)->assertStatus(202);
});

it('runs each generation on its own chosen model', function () {
    fakeGemini();
    chooseModel($this->other->id)->assertStatus(202);
    $chosen = Generation::query()->sole();
    $second = queuedOn($this->main);

    app(RunGeneration::class)->run($chosen->id);
    app(RunGeneration::class)->run($second->id);

    expect($chosen->fresh()->status)->toBe(GenerationStatus::Completed)
        ->and($chosen->fresh()->model_id)->toBe('model-other')
        ->and($second->fresh()->model_id)->toBe('model-main');
    Http::assertSent(fn ($request) => str_contains($request->url(), 'model-other'));
});

it('waits for the chosen model without swapping it or holding up the others', function () {
    fakeGemini();
    $waiting = queuedOn($this->other, 10);
    $next = queuedOn($this->main);
    coolDown($this->other);

    expect(app(RunGeneration::class)->run($waiting->id)->releaseAfterSeconds)->not->toBeNull()
        ->and($waiting->fresh()->status)->toBe(GenerationStatus::Queued);
    app(RunGeneration::class)->run($next->id);

    expect($next->fresh()->status)->toBe(GenerationStatus::Completed);
});

it('keeps the fair order inside one model', function () {
    queuedOn($this->main, 10);

    expect(app(RunGeneration::class)->run(queuedOn($this->main)->id)->reason)->toBe('older_waiting');
});

it('needs a chosen model', function () {
    chooseModel(null)->assertJsonValidationErrors(['model_id' => 'Choose an AI model.']);

    expect(Generation::query()->count())->toBe(0);
});

it('brings a model back when the admin turns it on again', function () {
    $this->other->update(['is_enabled' => false]);
    chooseModel($this->other->id)->assertJsonValidationErrorFor('model_id');

    $this->other->update(['is_enabled' => true]);
    chooseModel($this->other->id)->assertStatus(202);
});

it('always has a description for users: the admin\'s, or the one in config', function () {
    config(['ai.gemini.models.model-main.description' => 'Default text']);

    $this->actingAs($this->user)->get(route('generate'))->assertInertia(fn (Assert $page) => $page
        ->where('options.models.0.description', 'Default text')
        ->where('options.models.1.description', 'Fast'));
});
