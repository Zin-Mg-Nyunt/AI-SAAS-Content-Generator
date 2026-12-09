<?php

use App\Domain\Providers\Enums\HealthStatus;
use App\Domain\Providers\Models\AiProvider;
use App\Domain\Providers\Models\AiProviderModel;
use App\Domain\Providers\Models\ProviderHealthEvent;
use App\Domain\Providers\Models\ProviderHealthState;
use App\Domain\Providers\Models\ProviderLease;
use Database\Seeders\AiProviderSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('credentials are encrypted at rest and hidden from serialisation', function () {
    $provider = AiProvider::factory()->create(['credentials' => ['api_key' => 'secret-value-123']]);

    $stored = DB::table('ai_providers')->where('id', $provider->id)->value('credentials');

    expect($stored)->not->toContain('secret-value-123')
        ->and($provider->fresh()->credentials)->toBe(['api_key' => 'secret-value-123'])
        ->and($provider->fresh()->toArray())->not->toHaveKey('credentials')
        ->and($provider->fresh()->toJson())->not->toContain('secret-value-123');
});

test('a provider can exist without a key and starts disabled', function () {
    $provider = AiProvider::query()->create(['driver' => 'gemini', 'label' => 'Google Gemini'])->fresh();

    expect($provider->credentials)->toBeNull()
        ->and($provider->is_enabled)->toBeFalse();
});

test('a model starts with no limits, which mean not set', function () {
    $model = AiProvider::factory()->create()->models()->create([
        'model_id' => 'test-model', 'label' => 'Test', 'languages' => ['en'],
    ])->fresh();

    expect($model->rpm_limit)->toBeNull()
        ->and($model->tpm_limit)->toBeNull()
        ->and($model->rpd_limit)->toBeNull()
        ->and($model->is_enabled)->toBeFalse()
        ->and($model->is_active_for_generation)->toBeFalse()
        ->and($model->languages)->toBe(['en']);
});

test('at most one model can be active for generation', function () {
    AiProviderModel::factory()->active()->create();
    AiProviderModel::factory()->count(2)->create();

    expect(fn () => AiProviderModel::factory()->active()->create())->toThrow(QueryException::class);
    expect(AiProviderModel::where('is_active_for_generation', true)->count())->toBe(1);
});

test('the active model can be switched by clearing the old one first', function () {
    $first = AiProviderModel::factory()->active()->create();
    $second = AiProviderModel::factory()->create();

    DB::transaction(function () use ($first, $second) {
        $first->update(['is_active_for_generation' => false]);
        $second->update(['is_active_for_generation' => true]);
    });

    expect($second->fresh()->is_active_for_generation)->toBeTrue()
        ->and($first->fresh()->is_active_for_generation)->toBeFalse();
});

test('a model id is unique within its provider', function () {
    $provider = AiProvider::factory()->create();
    $provider->models()->create(['model_id' => 'same', 'label' => 'A', 'languages' => ['en']]);

    expect(fn () => $provider->models()->create(['model_id' => 'same', 'label' => 'B', 'languages' => ['en']]))
        ->toThrow(QueryException::class);
});

test('health state is one row per model, with an enum status', function () {
    $model = AiProviderModel::factory()->create();
    ProviderHealthState::create(['provider_model_id' => $model->id, 'status' => HealthStatus::CoolingDown]);

    expect($model->healthState->status)->toBe(HealthStatus::CoolingDown)
        ->and($model->healthState->consecutive_failures)->toBe(0)
        ->and(fn () => ProviderHealthState::create(['provider_model_id' => $model->id]))->toThrow(QueryException::class);
});

test('health events keep the history of status changes', function () {
    $model = AiProviderModel::factory()->create();
    ProviderHealthEvent::create([
        'provider_model_id' => $model->id,
        'from_status' => HealthStatus::Healthy,
        'to_status' => HealthStatus::CoolingDown,
        'reason' => 'rate_limit',
        'cooldown_until' => now()->addMinute(),
    ]);

    $event = $model->healthEvents()->sole();

    expect($event->to_status)->toBe(HealthStatus::CoolingDown)
        ->and($event->created_at)->not->toBeNull();
});

test('a generation holds at most one lease, and test leases need no generation', function () {
    $model = AiProviderModel::factory()->create();
    $ulid = '01JABCDEFGHJKMNPQRSTVWXYZ0';
    ProviderLease::create(['provider_model_id' => $model->id, 'generation_id' => $ulid, 'expires_at' => now()->addMinutes(3)]);
    ProviderLease::create(['provider_model_id' => $model->id, 'generation_id' => null, 'expires_at' => now()->addMinute()]);
    ProviderLease::create(['provider_model_id' => $model->id, 'generation_id' => null, 'expires_at' => now()->addMinute()]);

    expect(fn () => ProviderLease::create(['provider_model_id' => $model->id, 'generation_id' => $ulid, 'expires_at' => now()]))
        ->toThrow(QueryException::class)
        ->and($model->leases()->count())->toBe(3);
});

test('a usage window is one row per model, window and start', function () {
    $model = AiProviderModel::factory()->create();
    $start = now()->startOfMinute();
    $row = ['provider_model_id' => $model->id, 'window' => 'minute', 'window_start' => $start, 'requests' => 1, 'tokens' => 500];

    DB::table('provider_usage_windows')->insert($row);
    DB::table('provider_usage_windows')->insert([...$row, 'window' => 'day']);

    expect(fn () => DB::table('provider_usage_windows')->insert($row))->toThrow(QueryException::class)
        ->and(DB::table('provider_usage_windows')->count())->toBe(2);
});

test('deleting a model removes its health, leases and usage', function () {
    $model = AiProviderModel::factory()->create();
    ProviderHealthState::create(['provider_model_id' => $model->id]);
    ProviderLease::create(['provider_model_id' => $model->id, 'expires_at' => now()->addMinute()]);
    DB::table('provider_usage_windows')->insert(['provider_model_id' => $model->id, 'window' => 'day', 'window_start' => now()->startOfDay()]);

    $model->delete();

    expect(ProviderHealthState::count())->toBe(0)
        ->and(ProviderLease::count())->toBe(0)
        ->and(DB::table('provider_usage_windows')->count())->toBe(0);
});

test('the tables have the HLD columns', function () {
    expect(Schema::getColumnListing('ai_providers'))->toContain('driver', 'label', 'credentials', 'base_url', 'is_enabled', 'priority')
        ->and(Schema::getColumnListing('ai_provider_models'))->toContain('provider_id', 'model_id', 'is_active_for_generation', 'max_concurrency', 'rpm_limit', 'tpm_limit', 'rpd_limit', 'first_token_timeout_s', 'languages')
        ->and(Schema::getColumnListing('ai_provider_models'))->not->toContain('max_output_tokens')
        ->and(Schema::getColumnListing('provider_health_states'))->toContain('cooldown_until', 'cooldown_level', 'last_observed_at')
        ->and(Schema::getColumnListing('provider_usage_windows'))->toContain('window', 'window_start', 'requests', 'tokens');
});

test('the seeder creates only the free-tier model from config: off, no key, no limits, not active', function () {
    config(['ai.gemini.default_model' => 'configured-model-id']);

    $this->seed(AiProviderSeeder::class);

    $provider = AiProvider::sole();
    $model = $provider->models()->sole();

    expect($provider->driver)->toBe('gemini')
        ->and($provider->credentials)->toBeNull()
        ->and($provider->is_enabled)->toBeFalse()
        ->and($model->model_id)->toBe('configured-model-id')
        ->and($model->is_enabled)->toBeFalse()
        ->and($model->is_active_for_generation)->toBeFalse()
        ->and([$model->rpm_limit, $model->tpm_limit, $model->rpd_limit])->toBe([null, null, null]);
});

test('the seeder defaults to the free-tier model id and never overwrites existing providers', function () {
    expect(config('ai.gemini.default_model'))->toBe('gemini-3.5-flash-lite');

    $this->seed(AiProviderSeeder::class);
    AiProvider::sole()->update(['label' => 'Edited by admin']);
    $this->seed(AiProviderSeeder::class);

    expect(AiProvider::count())->toBe(1)
        ->and(AiProviderModel::count())->toBe(1)
        ->and(AiProvider::sole()->label)->toBe('Edited by admin');
});
