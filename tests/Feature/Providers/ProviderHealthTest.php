<?php

use App\Domain\Providers\Data\ProviderResult;
use App\Domain\Providers\Enums\ErrorClass;
use App\Domain\Providers\Enums\FinishKind;
use App\Domain\Providers\Enums\HealthStatus;
use App\Domain\Providers\Models\AiProviderModel;
use App\Domain\Providers\Models\ProviderHealthEvent;
use App\Domain\Providers\Models\ProviderHealthState;
use App\Domain\Providers\ProviderHealthService;
use App\Domain\Providers\ProviderSlots;
use Illuminate\Support\Facades\Log;

function ok(FinishKind $finish = FinishKind::Completed): ProviderResult
{
    return new ProviderResult('x', $finish, 'STOP', 1, 1, 10, 20);
}

function failure(ErrorClass $class, ?int $retryAfter = null, bool $daily = false): ProviderResult
{
    return ProviderResult::failed($class, 'test', 20, retryAfterSeconds: $retryAfter, dailyQuota: $daily);
}

function state(AiProviderModel $model): ProviderHealthState
{
    return ProviderHealthState::query()->findOrFail($model->id);
}

function record(AiProviderModel $model, ProviderResult $result, int $times = 1): void
{
    foreach (range(1, $times) as $ignored) {
        app(ProviderHealthService::class)->recordResult($model, $result);
    }
}

beforeEach(function () {
    $this->model = AiProviderModel::factory()->active()->withLimits()->create();
});

test('late failures from calls still running during a cooldown do not restart it', function () {
    record($this->model, failure(ErrorClass::Server), 3);
    $until = state($this->model)->cooldown_until;

    record($this->model, failure(ErrorClass::Server), 2);

    expect(state($this->model)->cooldown_until->timestamp)->toBe($until->timestamp)
        ->and(state($this->model)->cooldown_level)->toBe(0)
        ->and(state($this->model)->consecutive_failures)->toBe(5);
});

test('a success keeps the model healthy and records when', function () {
    record($this->model, ok());

    expect(state($this->model)->status)->toBe(HealthStatus::Healthy)
        ->and(state($this->model)->last_success_at)->not->toBeNull()
        ->and(state($this->model)->hasNoRecentTraffic())->toBeFalse();
});

test('three consecutive failures start a one-minute cooldown', function (ErrorClass $class) {
    record($this->model, failure($class), 2);
    expect(state($this->model)->status)->toBe(HealthStatus::Healthy);

    record($this->model, failure($class));

    expect(state($this->model)->status)->toBe(HealthStatus::CoolingDown)
        ->and(state($this->model)->cooldown_until->timestamp)->toBe(now()->addSeconds(60)->timestamp)
        ->and(ProviderHealthEvent::query()->where('reason', 'failures')->count())->toBe(1);
})->with([ErrorClass::Timeout, ErrorClass::Server, ErrorClass::Network]);

test('a success in between resets the failure count', function () {
    record($this->model, failure(ErrorClass::Server), 2);
    record($this->model, ok(FinishKind::MaxTokens));
    record($this->model, failure(ErrorClass::Server), 2);

    expect(state($this->model)->status)->toBe(HealthStatus::Healthy);
});

test('invalid requests and blocked content never make a model unhealthy', function (ErrorClass $class) {
    record($this->model, failure($class), 5);

    expect(state($this->model)->status)->toBe(HealthStatus::Healthy)
        ->and(state($this->model)->consecutive_failures)->toBe(0);
})->with([ErrorClass::InvalidRequest, ErrorClass::Blocked]);

test('a 429 cools down for the retry hint, or 60 seconds, without counting as a failure', function (?int $hint, int $seconds) {
    $this->freezeSecond();
    record($this->model, failure(ErrorClass::RateLimit, $hint));

    expect(state($this->model)->status)->toBe(HealthStatus::CoolingDown)
        ->and(state($this->model)->cooldown_until->timestamp)->toBe(now()->addSeconds($seconds)->timestamp)
        ->and(state($this->model)->consecutive_failures)->toBe(0);
})->with([[null, 60], [17, 17]]);

test('a daily quota cools down until the reset and a later short hint does not shorten it', function () {
    record($this->model, failure(ErrorClass::RateLimit, 4 * 3600, daily: true));
    record($this->model, failure(ErrorClass::RateLimit, 10));

    expect(state($this->model)->cooldown_until->timestamp)->toBe(now()->addSeconds(4 * 3600)->timestamp)
        ->and(ProviderHealthEvent::query()->latest('id')->value('reason'))->toBe('daily_quota');
});

test('the cooldown ladder steps up on repeated failure cooldowns and resets after an hour', function () {
    $slots = app(ProviderSlots::class);
    $expected = [60, 120, 300, 900, 900];

    foreach ($expected as $seconds) {
        record($this->model, failure(ErrorClass::Server), 3);
        expect(state($this->model)->cooldown_until->timestamp)->toBe(now()->addSeconds($seconds)->timestamp);

        $this->travel($seconds + 1)->seconds();
        $grant = $slots->acquire($this->model, ProviderSlots::PURPOSE_USER, null, 10);
        expect($grant->granted)->toBeTrue()->and($grant->recovery)->toBeTrue();
        $slots->release($grant->leaseId);
    }

    // A failed recovery call alone starts the next cooldown (HLD C4.4).
    expect(state($this->model)->status)->toBe(HealthStatus::Unhealthy);

    $this->travel(61)->minutes();
    record($this->model, failure(ErrorClass::Server));

    expect(state($this->model)->cooldown_until->timestamp)->toBe(now()->addSeconds(60)->timestamp)
        ->and(ProviderHealthEvent::query()->latest('id')->value('reason'))->toBe('recovery_failed');
});

test('a successful recovery call makes the model healthy again', function () {
    record($this->model, failure(ErrorClass::Timeout), 3);
    $this->travel(61)->seconds();
    app(ProviderSlots::class)->acquire($this->model, ProviderSlots::PURPOSE_USER, null, 10);

    record($this->model, ok());

    expect(state($this->model)->status)->toBe(HealthStatus::Healthy)
        ->and(ProviderHealthEvent::query()->pluck('reason')->all())->toBe(['failures', 'cooldown_ended', 'recovered']);
});

test('an auth error cools down every model of that provider and logs it as critical', function () {
    Log::spy();
    $sibling = AiProviderModel::factory()->for($this->model->provider, 'provider')->create();
    $otherProvider = AiProviderModel::factory()->create();

    record($this->model, failure(ErrorClass::Auth));

    expect(state($this->model)->status)->toBe(HealthStatus::CoolingDown)
        ->and(state($sibling)->status)->toBe(HealthStatus::CoolingDown)
        ->and(ProviderHealthState::query()->find($otherProvider->id))->toBeNull();
    Log::shouldHaveReceived('critical')->once()->withArgs(fn (string $message, array $context) => $context === ['provider_id' => $this->model->provider_id]);
});

test('admins can disable from any status, and enabling starts fresh and healthy', function () {
    $service = app(ProviderHealthService::class);
    record($this->model, failure(ErrorClass::Server), 3);

    $service->disable($this->model);
    expect(state($this->model)->status)->toBe(HealthStatus::Disabled);

    $service->enable($this->model);
    expect(state($this->model)->status)->toBe(HealthStatus::Healthy)
        ->and(state($this->model)->consecutive_failures)->toBe(0)
        ->and(state($this->model)->cooldown_level)->toBe(0)
        ->and(state($this->model)->cooldown_until)->toBeNull();
});

test('no recent traffic shows after 30 minutes without a call; the status itself stays', function () {
    record($this->model, ok());
    $this->travel(31)->minutes();

    expect(state($this->model)->hasNoRecentTraffic())->toBeTrue()
        ->and(state($this->model)->status)->toBe(HealthStatus::Healthy);
});
