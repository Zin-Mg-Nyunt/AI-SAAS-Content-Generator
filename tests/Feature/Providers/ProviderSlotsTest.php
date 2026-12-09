<?php

use App\Domain\Providers\Enums\HealthStatus;
use App\Domain\Providers\Models\AiProvider;
use App\Domain\Providers\Models\AiProviderModel;
use App\Domain\Providers\Models\ProviderLease;
use App\Domain\Providers\ProviderHealthService;
use App\Domain\Providers\ProviderSlots;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

function slots(): ProviderSlots
{
    return app(ProviderSlots::class);
}

function window(AiProviderModel $model, string $window): object
{
    return DB::table('provider_usage_windows')->where('provider_model_id', $model->id)->where('window', $window)->latest('window_start')->first();
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:05'));
});

test('a granted call takes a lease and charges one request and its token estimate', function () {
    $model = AiProviderModel::factory()->active()->withLimits()->create();

    $grant = slots()->acquire($model, ProviderSlots::PURPOSE_USER, '01JTESTGENERATION000000001', 500);

    expect($grant->granted)->toBeTrue()
        ->and($grant->recovery)->toBeFalse()
        ->and(ProviderLease::query()->find($grant->leaseId)->expires_at->timestamp)->toBe(now()->addSeconds(180)->timestamp)
        ->and(window($model, 'minute')->requests)->toBe(1)
        ->and(window($model, 'minute')->tokens)->toBe(500)
        ->and(window($model, 'day')->requests)->toBe(1);
});

test('the token estimate is prompt characters divided by 3 plus the output budget', function () {
    expect(ProviderSlots::estimateTokens(str_repeat('a', 300), 16384))->toBe(16484)
        ->and(ProviderSlots::estimateTokens('မင်္ဂလာ', 0))->toBe(3);
});

test('asking again for the same generation returns its live lease without charging twice', function () {
    $model = AiProviderModel::factory()->active()->withLimits()->create();
    $first = slots()->acquire($model, ProviderSlots::PURPOSE_USER, '01JTESTGENERATION000000001', 500);

    $again = slots()->acquire($model, ProviderSlots::PURPOSE_USER, '01JTESTGENERATION000000001', 500);

    expect($again->leaseId)->toBe($first->leaseId)->and(window($model, 'minute')->requests)->toBe(1);
});

test('calls beyond max concurrency wait until a lease is released or expires', function () {
    $model = AiProviderModel::factory()->active()->withLimits()->create(['max_concurrency' => 2]);
    $first = slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 10);
    slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 10);

    $third = slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 10);
    expect($third->granted)->toBeFalse()->and($third->reason)->toBe('busy')->and($third->permanent)->toBeFalse();

    slots()->release($first->leaseId);
    expect(slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 10)->granted)->toBeTrue();

    $this->travel(181)->seconds();
    expect(slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 10)->granted)->toBeTrue()
        ->and(ProviderLease::query()->where('expires_at', '<=', now())->count())->toBe(0);
});

test('RPM is enforced per minute and frees at the next minute', function () {
    $model = AiProviderModel::factory()->active()->withLimits(rpm: 2)->create(['max_concurrency' => 5]);
    slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 10);
    slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 10);

    $blocked = slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 10);
    expect($blocked->reason)->toBe('rpm')->and($blocked->retryAfterSeconds)->toBe(55);

    $this->travel(56)->seconds();
    expect(slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 10)->granted)->toBeTrue();
});

test('TPM counts the estimate and is corrected from reported usage', function () {
    $model = AiProviderModel::factory()->active()->withLimits(tpm: 1000)->create(['max_concurrency' => 5]);
    $first = slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 600);

    expect(slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 600)->reason)->toBe('tpm');

    slots()->correctTokens($model->id, $first, 200);
    expect(window($model, 'minute')->tokens)->toBe(200)
        ->and(window($model, 'day')->tokens)->toBe(200)
        ->and(slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 600)->granted)->toBeTrue();
});

test('a call larger than the TPM limit itself is refused for good', function () {
    $model = AiProviderModel::factory()->active()->withLimits(tpm: 1000)->create();

    $decision = slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 1001);

    expect($decision->reason)->toBe('too_large')->and($decision->permanent)->toBeTrue();
});

test('RPD resets at midnight Pacific time, not UTC', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 23:59:00', 'America/Los_Angeles'));
    $model = AiProviderModel::factory()->active()->withLimits(rpd: 1)->create();
    slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 10);

    $blocked = slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 10);
    expect($blocked->reason)->toBe('rpd')->and($blocked->retryAfterSeconds)->toBe(60);

    // 08:00 UTC is midnight Pacific in December.
    $this->travel(61)->seconds();
    expect(slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 10)->granted)->toBeTrue();
});

test('a user call is refused when any limit is not set', function (string $column) {
    $model = AiProviderModel::factory()->active()->withLimits()->create([$column => null]);

    $decision = slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 10);

    expect($decision->reason)->toBe('limits_not_set')->and($decision->permanent)->toBeTrue();
})->with(['rpm_limit', 'tpm_limit', 'rpd_limit']);

test('an admin test call works before limits are set', function () {
    $model = AiProviderModel::factory()->create();

    expect(slots()->acquire($model, ProviderSlots::PURPOSE_TEST, null, 10)->granted)->toBeTrue();
});

test('disabled or inactive models and disabled providers are refused for good', function (Closure $setup, string $reason) {
    $model = AiProviderModel::factory()->active()->withLimits()->create();
    $setup($model);

    $decision = slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 10);

    expect($decision->reason)->toBe($reason)->and($decision->permanent)->toBeTrue();
})->with([
    'model off' => [fn (AiProviderModel $model) => $model->update(['is_enabled' => false]), 'disabled'],
    'provider off' => [fn (AiProviderModel $model) => AiProvider::query()->whereKey($model->provider_id)->update(['is_enabled' => false]), 'disabled'],
    'not active' => [fn (AiProviderModel $model) => $model->update(['is_active_for_generation' => false]), 'not_active'],
    'health disabled' => [fn (AiProviderModel $model) => app(ProviderHealthService::class)->disable($model), 'disabled'],
]);

test('a cooling-down model waits; once it ends, one recovery call at a time is allowed', function () {
    $model = AiProviderModel::factory()->active()->withLimits()->create(['max_concurrency' => 2]);
    $health = app(ProviderHealthService::class);
    $state = $health->lockedState($model->id);
    $health->transition($state, HealthStatus::CoolingDown, 'failures', now()->addSeconds(60));
    $state->save();

    $waiting = slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 10);
    expect($waiting->reason)->toBe('cooling_down')->and($waiting->retryAfterSeconds)->toBe(60);

    $this->travel(61)->seconds();
    $recovery = slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 10);

    expect($recovery->granted)->toBeTrue()
        ->and($recovery->recovery)->toBeTrue()
        ->and(slots()->acquire($model, ProviderSlots::PURPOSE_USER, null, 10)->reason)->toBe('busy');
});
