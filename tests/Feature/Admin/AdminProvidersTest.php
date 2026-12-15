<?php

use App\Domain\Admin\Models\AdminActivityLog;
use App\Domain\Generation\Enums\AttemptOutcome;
use App\Domain\Generation\Enums\AttemptPurpose;
use App\Domain\Generation\Models\GenerationAttempt;
use App\Domain\Providers\Enums\ErrorClass;
use App\Domain\Providers\Enums\HealthStatus;
use App\Domain\Providers\Models\AiProvider;
use App\Domain\Providers\Models\AiProviderModel;
use App\Domain\Providers\Models\ProviderHealthState;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

const PROVIDER_KEY = 'AIzaFakeKeyForTestsOnly1234';

beforeEach(function () {
    config(['ai.gemini.models' => ['flash-test' => ['max_output_tokens' => 2048], 'flash-two' => ['max_output_tokens' => 1024]]]);
    $this->admin = User::factory()->superAdmin()->create();
});

function modelFields(array $overrides = []): array
{
    return [
        'model_id' => 'flash-test',
        'label' => 'Flash test',
        'is_enabled' => true,
        'user_description' => '',
        'max_concurrency' => 2,
        'rpm_limit' => 10,
        'tpm_limit' => 250_000,
        'rpd_limit' => 500,
        'first_token_timeout_s' => 15,
        'languages' => ['en', 'my'],
        ...$overrides,
    ];
}

it('keeps the page away from guests and ordinary users', function () {
    $this->get(route('admin.providers.show'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())->get(route('admin.providers.show'))->assertForbidden();
});

it('shows providers, models and health without ever sending the key', function () {
    $provider = AiProvider::factory()->create(['credentials' => ['api_key' => PROVIDER_KEY]]);
    $model = AiProviderModel::factory()->for($provider, 'provider')->withLimits()->create(['model_id' => 'flash-test']);

    $response = $this->actingAs($this->admin)->get(route('admin.providers.show', ['tab' => 'configuration']));

    $response->assertInertia(fn (Assert $page) => $page
        ->component('admin/Providers')
        ->where('tab', 'configuration')
        ->where('providers.0.api_key_hint', 'AIza…1234')
        ->where('models.0.id', $model->id)
        ->where('models.0.max_output_tokens', 2048)
        ->where('health.0.status', 'healthy')
        ->where('limits.timeoutMin', 5));

    expect($response->getContent())->not->toContain(PROVIDER_KEY);
});

it('adds a provider with an encrypted key and audits it without the key', function () {
    $this->actingAs($this->admin)->postJson(route('admin.providers.store'), [
        'label' => 'Google Gemini', 'api_key' => PROVIDER_KEY, 'priority' => 1, 'is_enabled' => true,
    ])->assertOk();

    $provider = AiProvider::query()->firstOrFail();
    expect($provider->credentials['api_key'])->toBe(PROVIDER_KEY)
        ->and($provider->driver)->toBe('gemini')
        ->and(DB::table('ai_providers')->value('credentials'))->not->toContain(PROVIDER_KEY);

    $log = AdminActivityLog::query()->where('action', 'provider.created')->firstOrFail();
    expect(json_encode($log->after))->not->toContain(PROVIDER_KEY)
        ->and($log->after['has_key'])->toBeTrue();
});

it('needs a key for a new provider but keeps the stored key when the field is blank', function () {
    $this->actingAs($this->admin)->postJson(route('admin.providers.store'), ['label' => 'G', 'priority' => 1, 'is_enabled' => true])
        ->assertUnprocessable()->assertJsonValidationErrors('api_key');

    $provider = AiProvider::factory()->create(['credentials' => ['api_key' => PROVIDER_KEY]]);
    $this->actingAs($this->admin)->putJson(route('admin.providers.update', $provider), ['label' => 'Renamed', 'api_key' => '', 'priority' => 2, 'is_enabled' => true])->assertOk();

    expect($provider->fresh()->credentials['api_key'])->toBe(PROVIDER_KEY)->and($provider->fresh()->label)->toBe('Renamed');

    $this->putJson(route('admin.providers.update', $provider), ['label' => 'Renamed', 'api_key' => 'AIzaNewKey9999', 'priority' => 2, 'is_enabled' => true])->assertOk();

    expect($provider->fresh()->credentials['api_key'])->toBe('AIzaNewKey9999');
    $log = AdminActivityLog::query()->where('action', 'provider.updated')->latest('id')->firstOrFail();
    expect($log->after['key_replaced'])->toBeTrue()->and(json_encode($log))->not->toContain('AIzaNewKey9999');
});

it('adds a model only when its developer settings exist and the id is new', function () {
    $provider = AiProvider::factory()->create();
    $this->actingAs($this->admin);

    $this->postJson(route('admin.providers.models.store'), modelFields(['model_id' => 'unknown-model']))
        ->assertUnprocessable()->assertJsonPath('message', fn (string $message) => str_contains($message, 'developer settings'));

    $this->postJson(route('admin.providers.models.store'), modelFields())->assertOk();

    $model = AiProviderModel::query()->firstOrFail();
    expect($model->provider_id)->toBe($provider->id)->and($model->rpm_limit)->toBe(10)->and($model->languages)->toBe(['en', 'my']);
    expect(ProviderHealthState::query()->find($model->id)->status)->toBe(HealthStatus::Healthy);

    $this->postJson(route('admin.providers.models.store'), modelFields())->assertUnprocessable()->assertJsonValidationErrors('model_id');
});

it('lets the limits stay blank only while the model is off and checks the other model fields', function () {
    AiProvider::factory()->create();
    $this->actingAs($this->admin);

    $this->postJson(route('admin.providers.models.store'), modelFields(['rpm_limit' => '', 'tpm_limit' => null, 'rpd_limit' => '']))
        ->assertUnprocessable()->assertJsonValidationErrors(['rpm_limit', 'tpm_limit', 'rpd_limit']);
    $this->postJson(route('admin.providers.models.store'), modelFields(['is_enabled' => false, 'rpm_limit' => '', 'tpm_limit' => null, 'rpd_limit' => '']))->assertOk();
    expect(AiProviderModel::query()->firstOrFail()->only(['rpm_limit', 'tpm_limit', 'rpd_limit']))->toBe(['rpm_limit' => null, 'tpm_limit' => null, 'rpd_limit' => null]);

    $this->postJson(route('admin.providers.models.store'), modelFields(['model_id' => 'flash-two', 'first_token_timeout_s' => 99, 'max_concurrency' => 0, 'languages' => []]))
        ->assertUnprocessable()->assertJsonValidationErrors(['first_token_timeout_s', 'max_concurrency', 'languages']);
});

it('keeps health in step with the model switch', function () {
    $model = AiProviderModel::factory()->withLimits()->create(['model_id' => 'flash-test']);
    $this->actingAs($this->admin);

    $this->putJson(route('admin.providers.models.enabled', $model), ['enabled' => false])->assertOk();
    expect($model->fresh()->is_enabled)->toBeFalse()->and(ProviderHealthState::query()->find($model->id)->status)->toBe(HealthStatus::Disabled);

    $this->putJson(route('admin.providers.models.enabled', $model), ['enabled' => true])->assertOk();
    expect(ProviderHealthState::query()->find($model->id)->status)->toBe(HealthStatus::Healthy);
    expect(AdminActivityLog::query()->whereIn('action', ['model.disabled', 'model.enabled'])->count())->toBe(2);
});

it('turns a provider off and on with an audit entry each time', function () {
    $provider = AiProvider::factory()->create();
    $this->actingAs($this->admin);

    $this->putJson(route('admin.providers.enabled', $provider), ['enabled' => false])->assertOk();
    $this->putJson(route('admin.providers.enabled', $provider), ['enabled' => false])->assertOk();

    expect($provider->fresh()->is_enabled)->toBeFalse()
        ->and(AdminActivityLog::query()->where('action', 'provider.disabled')->count())->toBe(1);
});

it('keeps several models on at once and refuses to turn on one without limits', function () {
    $provider = AiProvider::factory()->create();
    [$first, $second] = AiProviderModel::factory()->for($provider, 'provider')->withLimits()->count(2)->create(['is_enabled' => false]);
    $blank = AiProviderModel::factory()->for($provider, 'provider')->create(['is_enabled' => false]);
    $this->actingAs($this->admin);

    $this->putJson(route('admin.providers.models.enabled', $first), ['enabled' => true])->assertOk();
    $this->putJson(route('admin.providers.models.enabled', $second), ['enabled' => true])->assertOk();
    $this->putJson(route('admin.providers.models.enabled', $blank), ['enabled' => true])->assertUnprocessable();

    expect($first->fresh()->is_enabled)->toBeTrue()
        ->and($second->fresh()->is_enabled)->toBeTrue()
        ->and($blank->fresh()->is_enabled)->toBeFalse();
});

it('tests the connection with one real request kept out of user metrics and health', function () {
    config(['ai.gemini.models' => ['flash-test' => ['max_output_tokens' => 2048, 'thinking_level' => 'minimal']]]);
    $provider = AiProvider::factory()->create(['credentials' => ['api_key' => PROVIDER_KEY]]);
    $model = AiProviderModel::factory()->for($provider, 'provider')->create(['model_id' => 'flash-test']);
    Http::fake(['*' => Http::response('data: '.json_encode(['candidates' => [['content' => ['parts' => [['text' => 'OK']]], 'finishReason' => 'STOP']]])."\r\n\r\n")]);

    $this->actingAs($this->admin)->postJson(route('admin.providers.test', $provider))
        ->assertOk()->assertJsonPath('ok', true);

    Http::assertSentCount(1);
    $attempt = GenerationAttempt::query()->firstOrFail();
    expect($attempt->purpose)->toBe(AttemptPurpose::Test)
        ->and($attempt->generation_id)->toBeNull()
        ->and($attempt->outcome)->toBe(AttemptOutcome::Completed)
        ->and(ProviderHealthState::query()->find($model->id)?->last_observed_at)->toBeNull();

    $page = $this->get(route('admin.providers.show', ['tab' => 'configuration']));
    $page->assertInertia(fn (Assert $page) => $page
        ->where('providers.0.last_test.ok', true)
        ->where('attempts.0.outcome', 'test_ok')
        ->where('monitoring.attempts', 0));
    expect(AdminActivityLog::query()->where('action', 'provider.tested')->exists())->toBeTrue();
});

it('reports a failed test as a normal answer and leaves health alone', function () {
    config(['ai.gemini.models' => ['flash-test' => ['max_output_tokens' => 2048]]]);
    $provider = AiProvider::factory()->create();
    $model = AiProviderModel::factory()->for($provider, 'provider')->create(['model_id' => 'flash-test']);
    Http::fake(['*' => Http::response(['error' => ['message' => 'API key not valid']], 403)]);

    $this->actingAs($this->admin)->postJson(route('admin.providers.test', $provider))
        ->assertOk()->assertJsonPath('ok', false)->assertJsonPath('message', fn (string $message) => str_contains($message, 'auth'));

    expect(GenerationAttempt::query()->firstOrFail()->error_class)->toBe(ErrorClass::Auth)
        ->and(ProviderHealthState::query()->find($model->id)?->status ?? HealthStatus::Healthy)->toBe(HealthStatus::Healthy);
});

it('refuses to test a provider with no key, no model or switched off', function () {
    $this->actingAs($this->admin);

    $noModel = AiProvider::factory()->create();
    $this->postJson(route('admin.providers.test', $noModel))->assertUnprocessable();

    $noKey = AiProvider::factory()->withoutKey()->create();
    AiProviderModel::factory()->for($noKey, 'provider')->create(['model_id' => 'flash-test']);
    $this->postJson(route('admin.providers.test', $noKey))->assertUnprocessable();

    $off = AiProvider::factory()->create(['is_enabled' => false]);
    AiProviderModel::factory()->for($off, 'provider')->create(['model_id' => 'flash-test']);
    Http::fake();
    $this->postJson(route('admin.providers.test', $off))->assertUnprocessable();
    Http::assertNothingSent();
});

it('builds monitoring from user attempts only', function () {
    $provider = AiProvider::factory()->create();
    $model = AiProviderModel::factory()->for($provider, 'provider')->create(['model_id' => 'flash-test']);
    $attempt = fn (array $state) => GenerationAttempt::factory()->create(['provider_model_id' => $model->id, 'purpose' => AttemptPurpose::User, 'started_at' => now()->subMinutes(10), ...$state]);

    $attempt(['first_token_ms' => 800, 'total_ms' => 4000]);
    $attempt(['first_token_ms' => 1200, 'total_ms' => 8000]);
    $attempt(['outcome' => AttemptOutcome::Failed, 'error_class' => ErrorClass::Timeout, 'first_token_ms' => null, 'total_ms' => 15_000, 'message' => 'timeout']);
    $attempt(['outcome' => AttemptOutcome::Failed, 'error_class' => ErrorClass::RateLimit, 'http_status' => 429, 'first_token_ms' => null, 'total_ms' => 300]);
    $attempt(['outcome' => AttemptOutcome::Cancelled]);
    GenerationAttempt::factory()->create(['provider_model_id' => $model->id, 'purpose' => AttemptPurpose::Test, 'started_at' => now()->subMinutes(5)]);

    $this->actingAs($this->admin)->get(route('admin.providers.show', ['tab' => 'monitoring', 'range' => '24h']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('monitoring.attempts', 4)
            ->where('monitoring.success_rate', 0.5)
            ->where('monitoring.unit', 'hour')
            ->has('monitoring.buckets', 24)
            ->where('monitoring.first_token_ms.median', 800)
            ->where('monitoring.total_ms.p95', 15_000)
            ->where('monitoring.errors.0.error_class', 'rate_limit')
            ->has('monitoring.errors', 2)
            ->where('monitoring.failures', fn ($failures) => collect($failures)->pluck('count', 'error_class')->all() === ['timeout' => 1, 'rate_limit' => 1]));
});

it('lists cooldowns with what ended them and counts bars per range', function () {
    $model = AiProviderModel::factory()->create(['model_id' => 'flash-test']);
    $model->healthEvents()->create(['from_status' => 'healthy', 'to_status' => 'cooling_down', 'reason' => 'failures', 'cooldown_until' => now()->addMinute()]);
    $model->healthEvents()->create(['from_status' => 'cooling_down', 'to_status' => 'healthy', 'reason' => 'recovered']);
    $this->actingAs($this->admin);

    $this->get(route('admin.providers.show', ['tab' => 'monitoring']))->assertInertia(fn (Assert $page) => $page
        ->where('monitoring.cooldowns.0.reason', 'failures')
        ->where('monitoring.cooldowns.0.recovered_by', 'recovered'));

    foreach (['1h' => 12, '7d' => 7, '30d' => 30] as $range => $bars) {
        $this->get(route('admin.providers.show', ['tab' => 'monitoring', 'range' => $range]))
            ->assertInertia(fn (Assert $page) => $page->has('monitoring.buckets', $bars));
    }

    $this->get(route('admin.providers.show', ['tab' => 'monitoring', 'range' => '30d', 'per' => 'week']))
        ->assertInertia(fn (Assert $page) => $page->where('monitoring.unit', 'week')->has('monitoring.buckets', 5));
});

it('never puts a prompt or output into the provider page', function () {
    $model = AiProviderModel::factory()->create(['model_id' => 'flash-test']);
    GenerationAttempt::factory()->create(['provider_model_id' => $model->id, 'purpose' => AttemptPurpose::User, 'message' => 'redacted']);

    $props = $this->actingAs($this->admin)->get(route('admin.providers.show', ['tab' => 'configuration']))->viewData('page')['props'];

    expect(array_keys($props['attempts'][0]))->not->toContain('prompt', 'output', 'content');
});

it('lists config models without a row as not set up', function () {
    $this->actingAs($this->admin);
    $available = fn (): array => $this->get(route('admin.providers.show', ['tab' => 'configuration']))->viewData('page')['props']['availableModels'];
    expect($available())->toBe([]);

    AiProviderModel::factory()->for(AiProvider::factory(), 'provider')->create(['model_id' => 'flash-test']);
    expect($available())->toBe([['model_id' => 'flash-two', 'default_description' => null, 'max_output_tokens' => 1024]]);

    $this->postJson(route('admin.providers.models.store'), modelFields(['model_id' => 'flash-two']))->assertOk();
    expect($available())->toBe([]);
});

it('gives every configured model a sensible output limit', function () {
    // Written as 65,536, PHP reads 65 and drops the rest.
    $models = (require config_path('ai.php'))['gemini']['models'];

    foreach ($models as $settings) {
        expect($settings['max_output_tokens'])->toBeGreaterThanOrEqual(1024)
            ->and(array_filter(array_keys($settings), 'is_int'))->toBe([]);
    }
});

it('saves the description users see, trimmed, or none', function () {
    $provider = AiProvider::factory()->create(['credentials' => ['api_key' => PROVIDER_KEY]]);
    $model = AiProviderModel::factory()->for($provider, 'provider')->create(['model_id' => 'flash-test']);
    $this->actingAs($this->admin);

    $this->putJson(route('admin.providers.models.update', $model), modelFields(['user_description' => ' Fast ']))->assertOk();
    expect($model->fresh()->user_description)->toBe('Fast');

    $this->putJson(route('admin.providers.models.update', $model), modelFields(['user_description' => '']))->assertOk();
    expect($model->fresh()->user_description)->toBeNull();
});

it('has a default description for users on every model in the real config', function () {
    $models = (require config_path('ai.php'))['gemini']['models'];

    expect(collect($models)->filter(fn (array $model) => ($model['description'] ?? '') === '')->keys()->all())->toBe([]);
});
