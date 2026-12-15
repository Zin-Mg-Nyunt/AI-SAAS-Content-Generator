<?php

use App\Domain\Admin\SettingsRepository;
use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\Enums\ReservationStatus;
use App\Domain\Catalog\Models\CustomTone;
use App\Domain\Catalog\Models\SystemTone;
use App\Domain\Catalog\Models\Template;
use App\Domain\Catalog\Models\TemplateCategory;
use App\Domain\Generation\Actions\StartGeneration;
use App\Domain\Generation\Data\StartGenerationInput;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Enums\OutputLength;
use App\Domain\Generation\Enums\ToneType;
use App\Domain\Generation\Jobs\ProcessGeneration;
use App\Domain\Generation\Models\Generation;
use App\Domain\Providers\Models\AiProvider;
use App\Domain\Providers\Models\AiProviderModel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function () {
    Queue::fake();
    $this->user = User::factory()->create();
    app(CreditLedger::class)->grant($this->user, 5);
    $this->template = Template::factory()->create(['system_prompt' => 'Secret template instructions.']);
    $provider = AiProvider::factory()->create(['driver' => 'gemini', 'credentials' => ['api_key' => 'fake-key']]);
    $this->model = AiProviderModel::factory()->for($provider, 'provider')->withLimits()->create();
    config(['ai.gemini.models' => [$this->model->model_id => ['max_output_tokens' => 100]]]);
    $this->tone = SystemTone::factory()->create(['style_instructions' => 'Be clear.']);
});

/** Undoes Queue::fake() so jobs go to the real `jobs` table of the test database. */
function useRealDatabaseQueue(): void
{
    config(['queue.default' => 'database']);
    app()->forgetInstance('queue');
    Queue::clearResolvedInstances();
}

function startPayload(array $overrides = []): array
{
    return array_merge([
        'template_id' => test()->template->id,
        'prompt' => 'What is a React component?',
        'tone_type' => 'system',
        'tone_id' => test()->tone->id,
        'language' => 'en',
        'model_id' => test()->model->id,
        'output_length' => 'medium',
        'client_request_id' => (string) Str::uuid(),
    ], $overrides);
}

test('a valid request is queued, reserves the cost and dispatches the job', function () {
    $response = $this->actingAs($this->user)->postJson(route('generations.store'), startPayload());

    $generation = Generation::query()->sole();
    $response->assertStatus(202)->assertExactJson(['generation' => [
        'id' => $generation->id,
        'status' => 'queued',
        'created_at' => $generation->created_at->toJSON(),
    ]]);

    expect($generation->status)->toBe(GenerationStatus::Queued)
        ->and($generation->active_user_id)->toBe($this->user->id)
        ->and($generation->queued_at)->not->toBeNull()
        ->and($generation->reservation->status)->toBe(ReservationStatus::Reserved)
        ->and($this->user->wallet->fresh()->reserved)->toBe(1)
        ->and($this->user->wallet->fresh()->balance)->toBe(5);

    Queue::assertPushedOn('generations', ProcessGeneration::class, fn (ProcessGeneration $job) => $job->generationId === $generation->id);
});

test('the snapshot freezes template, tone and cost but never reaches the browser', function () {
    app(SettingsRepository::class)->update('credits', ['generation_cost' => 2]);

    $response = $this->actingAs($this->user)->postJson(route('generations.store'), startPayload());
    $generation = Generation::query()->sole();

    expect($generation->snapshot['template']['system_prompt'])->toBe('Secret template instructions.')
        ->and($generation->snapshot['tone'])->toMatchArray(['type' => 'system', 'id' => $this->tone->id, 'style_instructions' => 'Be clear.'])
        ->and($generation->snapshot['cost'])->toBe(2)
        ->and($generation->reservation->amount)->toBe(2)
        ->and($response->getContent())->not->toContain('Secret template instructions')->not->toContain('React component');
});

test('a repeated request with the same client_request_id returns the same generation', function () {
    $payload = startPayload();

    $first = $this->actingAs($this->user)->postJson(route('generations.store'), $payload)->json('generation.id');
    $second = $this->actingAs($this->user)->postJson(route('generations.store'), $payload)->assertStatus(202)->json('generation.id');

    expect($second)->toBe($first)
        ->and(Generation::query()->count())->toBe(1)
        ->and($this->user->wallet->fresh()->reserved)->toBe(1);
    Queue::assertPushed(ProcessGeneration::class, 1);
});

test('a second generation while one is active is refused with 409 before any credit moves', function () {
    $active = Generation::factory()->for($this->user)->streaming()->create();

    $this->actingAs($this->user)->postJson(route('generations.store'), startPayload())
        ->assertStatus(409)
        ->assertExactJson([
            'code' => 'generation_active',
            'message' => 'A generation is already running.',
            'generation' => ['id' => $active->id, 'status' => 'streaming', 'created_at' => $active->created_at->toJSON()],
        ]);

    expect(Generation::query()->count())->toBe(1)
        ->and($this->user->wallet->fresh()->reserved)->toBe(0);
    Queue::assertNothingPushed();
});

test('a new generation can start once the previous one ended', function () {
    Generation::factory()->for($this->user)->ended(GenerationStatus::Failed)->create();

    $this->actingAs($this->user)->postJson(route('generations.store'), startPayload())->assertStatus(202);
});

test('too few available credits are refused with 402', function () {
    $poor = User::factory()->create();

    $this->actingAs($poor)->postJson(route('generations.store'), startPayload())
        ->assertStatus(402)
        ->assertJson(['code' => 'insufficient_credits']);

    expect(Generation::query()->count())->toBe(0);
});

test('maintenance blocks ordinary users but not the superadmin', function () {
    app(SettingsRepository::class)->update('maintenance', ['enabled' => true, 'message' => 'Back soon.']);

    $this->actingAs($this->user)->postJson(route('generations.store'), startPayload())
        ->assertStatus(423)
        ->assertExactJson(['code' => 'maintenance', 'message' => 'Back soon.']);

    $admin = User::factory()->superAdmin()->create();
    app(CreditLedger::class)->grant($admin, 1);

    $this->actingAs($admin)->postJson(route('generations.store'), startPayload())->assertStatus(202);
});

test('guests and unverified users cannot start a generation', function () {
    $this->postJson(route('generations.store'), startPayload())->assertUnauthorized();

    $this->actingAs(User::factory()->unverified()->create())
        ->postJson(route('generations.store'), startPayload())
        ->assertForbidden();

    expect(Generation::query()->count())->toBe(0);
});

test('the template and tone must still be available to this user', function (Closure $payload, string $field) {
    $this->actingAs($this->user)->postJson(route('generations.store'), $payload())
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(Generation::query()->count())->toBe(0)
        ->and($this->user->wallet->fresh()->reserved)->toBe(0);
})->with([
    'inactive template' => [fn () => startPayload(['template_id' => Template::factory()->inactive()->create()->id]), 'template_id'],
    'template in an inactive category' => [fn () => startPayload(['template_id' => Template::factory()->for(TemplateCategory::factory()->state(['is_active' => false]), 'category')->create()->id]), 'template_id'],
    'missing template' => [fn () => startPayload(['template_id' => 999999]), 'template_id'],
    'inactive system tone' => [fn () => startPayload(['tone_id' => SystemTone::factory()->inactive()->create()->id]), 'tone_id'],
    "another user's custom tone" => [fn () => startPayload(['tone_type' => 'custom', 'tone_id' => CustomTone::factory()->create()->id]), 'tone_id'],
]);

test('a custom tone of the user is accepted and snapshotted', function () {
    $tone = CustomTone::factory()->for($this->user)->create(['sample_content' => str_repeat('My style. ', 10)]);

    $this->actingAs($this->user)->postJson(route('generations.store'), startPayload(['tone_type' => 'custom', 'tone_id' => $tone->id]))
        ->assertStatus(202);

    expect(Generation::query()->sole()->snapshot['tone'])->toMatchArray(['type' => 'custom', 'id' => $tone->id, 'name' => $tone->name]);
});

test('the request shape is validated', function (array $overrides, string $field) {
    $this->actingAs($this->user)->postJson(route('generations.store'), startPayload($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'empty prompt' => [['prompt' => '   '], 'prompt'],
    'prompt too long' => [['prompt' => str_repeat('a', 2001)], 'prompt'],
    'unknown language' => [['language' => 'fr'], 'language'],
    'unknown tone type' => [['tone_type' => 'other'], 'tone_type'],
    'request id not a uuid' => [['client_request_id' => 'abc'], 'client_request_id'],
]);

test('a Burmese prompt is stored intact', function () {
    $this->actingAs($this->user)->postJson(route('generations.store'), startPayload(['prompt' => 'React ဆိုတာ ဘာလဲ', 'language' => 'my']))
        ->assertStatus(202);

    $generation = Generation::query()->sole();

    expect($generation->getAttribute('prompt'))->toBe('React ဆိုတာ ဘာလဲ')->and($generation->language)->toBe('my');
});

test('the seventh request in a minute is rate limited, even with the same client_request_id', function () {
    $payload = startPayload();

    foreach (range(1, 6) as $ignored) {
        $this->actingAs($this->user)->postJson(route('generations.store'), $payload)->assertStatus(202);
    }

    $this->actingAs($this->user)->postJson(route('generations.store'), $payload)
        ->assertStatus(429)
        ->assertJson(['code' => 'rate_limited']);
});

test('on the database queue the job row is written in the same transaction as the generation', function () {
    useRealDatabaseQueue();

    $this->actingAs($this->user)->postJson(route('generations.store'), startPayload())->assertStatus(202);

    $generation = Generation::query()->sole();
    $job = DB::table('jobs')->sole();

    expect($job->queue)->toBe('generations')
        ->and(json_decode($job->payload, true)['displayName'])->toBe(ProcessGeneration::class)
        ->and($job->payload)->toContain($generation->id);
});

test('a start that rolls back after the dispatch leaves no job on the database queue', function () {
    useRealDatabaseQueue();

    try {
        DB::transaction(function () {
            app(StartGeneration::class)->handle($this->user, new StartGenerationInput(
                templateId: $this->template->id,
                prompt: 'What is a React component?',
                toneType: ToneType::System,
                toneId: $this->tone->id,
                language: 'en',
                clientRequestId: (string) Str::uuid(),
                modelId: $this->model->id,
                outputLength: OutputLength::Medium,
            ));

            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }

    expect(Generation::query()->count())->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(0);
});

test('maintenance stored as a truthy non-boolean value still blocks ordinary users', function (mixed $enabled) {
    app(SettingsRepository::class)->update('maintenance', ['enabled' => $enabled, 'message' => 'Back soon.']);

    $this->actingAs($this->user)->postJson(route('generations.store'), startPayload())
        ->assertStatus(423)
        ->assertExactJson(['code' => 'maintenance', 'message' => 'Back soon.']);

    expect(Generation::query()->count())->toBe(0);
})->with([1, '1']);
