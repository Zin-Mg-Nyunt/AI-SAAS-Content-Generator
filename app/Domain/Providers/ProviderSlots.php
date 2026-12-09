<?php

namespace App\Domain\Providers;

use App\Domain\Providers\Data\SlotDecision;
use App\Domain\Providers\Enums\HealthStatus;
use App\Domain\Providers\Models\AiProviderModel;
use App\Domain\Providers\Models\ProviderLease;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Concurrency leases and the RPM / TPM / RPD windows (HLD C4.5, D-046). `acquire()` is one short
 * transaction: lock the model row (serialises the two workers), then its health row, then count
 * leases and usage. A call starts only when the model is enabled, healthy enough, below
 * `max_concurrency` and inside all three limits; the windows are charged in the same transaction,
 * so two workers can never overrun a limit. Nothing here waits on the provider.
 *
 * Rules beyond the HLD (D-045, D-046): a user call needs all three limits set (null is "not set",
 * never "unlimited"); an unhealthy model gets one recovery call at a time; a call whose token
 * estimate exceeds the TPM limit itself is refused for good instead of waiting forever.
 */
class ProviderSlots
{
    public const string PURPOSE_USER = 'user';

    public const string PURPOSE_TEST = 'test';

    public function __construct(private ProviderHealthService $health) {}

    /** HLD C4.5: prompt characters ÷ 3 + maxOutputTokens, corrected later from reported usage. */
    public static function estimateTokens(string $promptText, int $maxOutputTokens): int
    {
        return (int) ceil(mb_strlen($promptText) / 3) + $maxOutputTokens;
    }

    public function acquire(AiProviderModel $model, string $purpose, ?string $generationId, int $estimatedTokens): SlotDecision
    {
        return DB::transaction(function () use ($model, $purpose, $generationId, $estimatedTokens): SlotDecision {
            $now = now();
            $locked = AiProviderModel::query()->with('provider:id,is_enabled')->whereKey($model->id)->lockForUpdate()->first();

            if ($locked === null || ! $locked->is_enabled || ! $locked->provider->is_enabled) {
                return SlotDecision::refuse('disabled');
            }

            $limitsSet = $locked->rpm_limit !== null && $locked->tpm_limit !== null && $locked->rpd_limit !== null;

            if ($purpose === self::PURPOSE_USER) {
                if (! $locked->is_active_for_generation) {
                    return SlotDecision::refuse('not_active');
                }

                if (! $limitsSet) {
                    return SlotDecision::refuse('limits_not_set');
                }

                if ($estimatedTokens > $locked->tpm_limit) {
                    return SlotDecision::refuse('too_large');
                }
            }

            $state = $this->health->lockedState($locked->id);

            if ($state->status === HealthStatus::Disabled) {
                return SlotDecision::refuse('disabled');
            }

            if ($state->status === HealthStatus::CoolingDown) {
                if ($state->cooldown_until !== null && $state->cooldown_until->gt($now)) {
                    return SlotDecision::wait('cooling_down', (int) ceil($now->diffInSeconds($state->cooldown_until)));
                }

                // The cooldown is over: the next real call is the recovery check (HLD C4.4).
                $this->health->transition($state, HealthStatus::Unhealthy, 'cooldown_ended', null);
                $state->save();
            }

            $recovery = $state->status === HealthStatus::Unhealthy;

            if ($generationId !== null) {
                $existing = ProviderLease::query()->where('generation_id', $generationId)->where('expires_at', '>', $now)->first();

                if ($existing !== null) {
                    return new SlotDecision(granted: true, leaseId: $existing->id, recovery: $recovery);
                }
            }

            $activeLeases = ProviderLease::query()
                ->where('provider_model_id', $locked->id)
                ->where('expires_at', '>', $now)
                ->count();

            if ($activeLeases >= ($recovery ? 1 : $locked->max_concurrency)) {
                return SlotDecision::wait('busy');
            }

            $minuteStart = $now->copy()->startOfMinute();
            $dayStart = $now->copy()->setTimezone((string) config('ai.quota_day_timezone'))->startOfDay()->setTimezone((string) config('app.timezone'));
            ['minute' => $minute, 'day' => $day] = $this->lockedWindows($locked->id, $minuteStart, $dayStart);

            if ($limitsSet) {
                if ($locked->rpm_limit < $minute['requests'] + 1) {
                    return SlotDecision::wait('rpm', $this->secondsUntil($minuteStart->copy()->addMinute()));
                }

                if ($locked->tpm_limit < $minute['tokens'] + $estimatedTokens) {
                    return SlotDecision::wait('tpm', $this->secondsUntil($minuteStart->copy()->addMinute()));
                }

                if ($locked->rpd_limit < $day['requests'] + 1) {
                    return SlotDecision::wait('rpd', $this->secondsUntil($dayStart->copy()->addDay()));
                }
            }

            ProviderLease::query()->where('provider_model_id', $locked->id)->where('expires_at', '<=', $now)->delete();

            $lease = ProviderLease::query()->create([
                'provider_model_id' => $locked->id,
                'generation_id' => $generationId,
                'expires_at' => $now->copy()->addSeconds((int) config('ai.lease_seconds')),
            ]);

            $this->charge($locked->id, 'minute', $minuteStart, $minute, $estimatedTokens);
            $this->charge($locked->id, 'day', $dayStart, $day, $estimatedTokens);

            return new SlotDecision(
                granted: true,
                leaseId: $lease->id,
                recovery: $recovery,
                minuteWindowStart: $minuteStart,
                dayWindowStart: $dayStart,
                estimatedTokens: $estimatedTokens,
            );
        });
    }

    /** Frees the slot as soon as the call ends; an unreleased lease expires on its own. */
    public function release(int $leaseId): void
    {
        ProviderLease::query()->whereKey($leaseId)->delete();
    }

    /**
     * Replaces the token estimate with the provider's reported usage (input + output, thinking
     * included) in the windows the call was charged to (HLD C4.5).
     */
    public function correctTokens(int $providerModelId, SlotDecision $grant, int $actualTokens): void
    {
        $delta = $actualTokens - $grant->estimatedTokens;

        if ($delta === 0 || ! $grant->granted) {
            return;
        }

        DB::transaction(function () use ($providerModelId, $grant, $delta): void {
            foreach (['minute' => $grant->minuteWindowStart, 'day' => $grant->dayWindowStart] as $window => $start) {
                if ($start === null) {
                    continue;
                }

                $row = $this->windowQuery($providerModelId, $window, $start)->lockForUpdate()->first(['tokens']);

                if ($row !== null) {
                    $this->windowQuery($providerModelId, $window, $start)
                        ->update(['tokens' => max(0, (int) $row->tokens + $delta)]);
                }
            }
        });
    }

    /**
     * The minute and day rows, created if missing, locked for this transaction.
     *
     * @return array{minute: array{requests: int, tokens: int}, day: array{requests: int, tokens: int}}
     */
    private function lockedWindows(int $providerModelId, CarbonInterface $minuteStart, CarbonInterface $dayStart): array
    {
        $starts = ['minute' => $minuteStart, 'day' => $dayStart];
        $counts = [];

        foreach ($starts as $window => $start) {
            DB::table('provider_usage_windows')->insertOrIgnore([
                'provider_model_id' => $providerModelId,
                'window' => $window,
                'window_start' => $start,
            ]);

            $row = $this->windowQuery($providerModelId, $window, $start)->lockForUpdate()->first(['requests', 'tokens']);
            $counts[$window] = ['requests' => (int) ($row->requests ?? 0), 'tokens' => (int) ($row->tokens ?? 0)];
        }

        return ['minute' => $counts['minute'], 'day' => $counts['day']];
    }

    /**
     * Adds one request and its tokens to a window row locked by lockedWindows().
     *
     * @param  array{requests: int, tokens: int}  $current
     */
    private function charge(int $providerModelId, string $window, CarbonInterface $start, array $current, int $tokens): void
    {
        $this->windowQuery($providerModelId, $window, $start)->update([
            'requests' => $current['requests'] + 1,
            'tokens' => $current['tokens'] + max(0, $tokens),
        ]);
    }

    private function windowQuery(int $providerModelId, string $window, CarbonInterface $start): Builder
    {
        return DB::table('provider_usage_windows')
            ->where('provider_model_id', $providerModelId)
            ->where('window', $window)
            ->where('window_start', $start);
    }

    private function secondsUntil(CarbonInterface $moment): int
    {
        return max(1, (int) ceil(now()->diffInSeconds($moment)));
    }
}
