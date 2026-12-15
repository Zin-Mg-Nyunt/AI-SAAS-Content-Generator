<?php

namespace App\Domain\Providers;

use App\Domain\Providers\Data\ProviderResult;
use App\Domain\Providers\Enums\ErrorClass;
use App\Domain\Providers\Enums\HealthStatus;
use App\Domain\Providers\Models\AiProviderModel;
use App\Domain\Providers\Models\ProviderHealthEvent;
use App\Domain\Providers\Models\ProviderHealthState;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Model health from real calls (HLD C4.4, D-046):
 * - Completed or MAX_TOKENS: success; an unhealthy model recovers to Healthy.
 * - 429: cooling down for the retry hint (or 60 s; a daily quota until the Pacific-time reset),
 *   without counting as a failure.
 * - Timeout, 5xx, network, mid-stream failure: a failure. Three in a row, or a failed recovery call,
 *   start a failure cooldown of 1, 2, 5 then 15 minutes; a new one within `cooldown_repeat_minutes`
 *   of the last takes the next step.
 * - Auth (401/402/403): every model of that provider cools down at once; logged as Critical.
 * - Invalid request and blocked content: observed only.
 * When a cooldown ends the model is Unhealthy and the next real call is the recovery check
 * (ProviderSlots allows one call at a time then). Test Connection results never change health.
 * Each change is one short transaction locking only health rows, in model id order.
 */
class ProviderHealthService
{
    private const array FAILURE_COOLDOWN_REASONS = ['failures', 'recovery_failed', 'auth'];

    public function recordResult(AiProviderModel $model, ProviderResult $result): void
    {
        if ($result->errorClass === ErrorClass::Auth) {
            $this->coolDownProvider($model);

            return;
        }

        // Google retired or renamed it, or the id has a typo (HLD R5).
        if ($result->errorClass === ErrorClass::InvalidRequest && $result->httpStatus === 404) {
            Log::critical('AI provider does not know the model', ['provider_model_id' => $model->id, 'http_status' => 404]);
        }

        $cooledDown = DB::transaction(function () use ($model, $result): bool {
            $state = $this->lockedState($model->id);
            $cooledDown = false;
            $now = now();
            $state->last_observed_at = $now;

            if ($result->providerWorked()) {
                $state->last_success_at = $now;
                $state->consecutive_failures = 0;

                if (in_array($state->status, [HealthStatus::Unhealthy, HealthStatus::CoolingDown], true)) {
                    $this->transition($state, HealthStatus::Healthy, 'recovered', null);
                }
            } elseif ($result->errorClass === ErrorClass::RateLimit) {
                $seconds = $result->retryAfterSeconds ?? (int) config('ai.health.rate_limit_cooldown');
                $until = $now->addSeconds($seconds);

                if ($state->status !== HealthStatus::CoolingDown || $state->cooldown_until === null || $state->cooldown_until->lt($until)) {
                    $this->transition($state, HealthStatus::CoolingDown, $result->dailyQuota ? 'daily_quota' : 'rate_limit', $until);
                }
            } elseif ($result->errorClass?->countsAsFailure() === true) {
                $state->last_failure_at = $now;
                $state->consecutive_failures++;

                // A call that was still running when a cooldown began may fail later: it is
                // counted, but only Healthy (threshold) or Unhealthy (recovery) start a cooldown.
                if ($state->status === HealthStatus::Unhealthy) {
                    $this->startFailureCooldown($state, 'recovery_failed');
                    $cooledDown = true;
                } elseif ($state->status === HealthStatus::Healthy && $state->consecutive_failures >= (int) config('ai.health.consecutive_failures')) {
                    $this->startFailureCooldown($state, 'failures');
                    $cooledDown = true;
                }
            }

            $state->save();

            return $cooledDown;
        });

        if ($cooledDown && ! $this->hasHealthyModel()) {
            Log::critical('All AI models are unhealthy', ['provider_model_id' => $model->id, 'error_class' => $result->errorClass?->value, 'http_status' => $result->httpStatus]);
        }
    }

    /** Whether any model that is switched on is Healthy; one without a health row counts (HLD C4.4). */
    private function hasHealthyModel(): bool
    {
        return AiProviderModel::query()
            ->where('is_enabled', true)
            ->whereRelation('provider', 'is_enabled', true)
            ->where(fn ($query) => $query->doesntHave('healthState')->orWhereRelation('healthState', 'status', HealthStatus::Healthy->value))
            ->exists();
    }

    /** Admin turned the model off (HLD C4.4: any status → Disabled). */
    public function disable(AiProviderModel $model): void
    {
        DB::transaction(function () use ($model): void {
            $state = $this->lockedState($model->id);
            $this->transition($state, HealthStatus::Disabled, 'admin_disabled', null);
            $state->save();
        });
    }

    /** Admin turned the model on again: a fresh Healthy state (HLD C4.4). */
    public function enable(AiProviderModel $model): void
    {
        DB::transaction(function () use ($model): void {
            $state = $this->lockedState($model->id);
            $state->consecutive_failures = 0;
            $state->cooldown_level = 0;
            $this->transition($state, HealthStatus::Healthy, 'admin_enabled', null);
            $state->save();
        });
    }

    /**
     * The model's health row, created Healthy if missing, locked for this transaction.
     */
    public function lockedState(int $providerModelId): ProviderHealthState
    {
        DB::table('provider_health_states')->insertOrIgnore([
            'provider_model_id' => $providerModelId,
            'status' => HealthStatus::Healthy->value,
            'status_since' => now(),
        ]);

        return ProviderHealthState::query()->whereKey($providerModelId)->lockForUpdate()->firstOrFail();
    }

    /** Records a status change and its event; the caller saves the state. */
    public function transition(ProviderHealthState $state, HealthStatus $to, string $reason, ?CarbonInterface $cooldownUntil): void
    {
        $from = $state->status;
        $state->status = $to;
        $state->cooldown_until = $cooldownUntil;

        if ($from !== $to) {
            $state->status_since = now();
        }

        ProviderHealthEvent::query()->create([
            'provider_model_id' => $state->provider_model_id,
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason,
            'cooldown_until' => $cooldownUntil,
        ]);
    }

    private function startFailureCooldown(ProviderHealthState $state, string $reason): void
    {
        $steps = array_values((array) config('ai.health.cooldown_steps'));
        $isRepeat = ProviderHealthEvent::query()
            ->where('provider_model_id', $state->provider_model_id)
            ->where('to_status', HealthStatus::CoolingDown->value)
            ->whereIn('reason', self::FAILURE_COOLDOWN_REASONS)
            ->where('created_at', '>=', now()->subMinutes((int) config('ai.health.cooldown_repeat_minutes')))
            ->exists();

        $state->cooldown_level = $isRepeat ? min($state->cooldown_level + 1, count($steps) - 1) : 0;

        $this->transition($state, HealthStatus::CoolingDown, $reason, now()->addSeconds((int) $steps[$state->cooldown_level]));
    }

    /** An auth error means the key is bad for every model of that provider (HLD C4.4). */
    private function coolDownProvider(AiProviderModel $model): void
    {
        $modelIds = AiProviderModel::query()
            ->where('provider_id', $model->provider_id)
            ->orderBy('id')
            ->pluck('id');

        DB::transaction(function () use ($modelIds): void {
            foreach ($modelIds as $modelId) {
                $state = $this->lockedState($modelId);
                $state->last_observed_at = now();
                $state->last_failure_at = now();
                $state->consecutive_failures++;

                if ($state->status !== HealthStatus::Disabled) {
                    $this->startFailureCooldown($state, 'auth');
                }

                $state->save();
            }
        });

        // Never the key or the response body: only which provider failed.
        Log::critical('AI provider rejected its credentials', ['provider_id' => $model->provider_id]);
    }
}
