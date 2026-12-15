<?php

namespace App\Domain\Providers;

use App\Domain\Generation\Enums\AttemptOutcome;
use App\Domain\Generation\Enums\AttemptPurpose;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\ModelChoices;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Models\GenerationAttempt;
use App\Domain\Providers\Enums\ErrorClass;
use App\Domain\Providers\Enums\HealthStatus;
use App\Domain\Providers\Models\AiProvider;
use App\Domain\Providers\Models\AiProviderModel;
use App\Domain\Providers\Models\ProviderHealthEvent;
use App\Domain\Providers\Models\ProviderLease;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Props of Admin → AI Providers (HLD A7 row 7, B5.5): metadata only, never a prompt, an output
 * or a key (G-9, C7.5). Monitoring reads the user attempts directly; Test Connection attempts
 * stay out of every metric (C4.4).
 */
class AdminProviderPage
{
    public const int TIMEOUT_MIN = 5;

    public const int TIMEOUT_MAX = 30;

    private const int ROWS = 20;

    /** Range => [bar size, bar count, seconds per bar]. */
    private const array RANGES = [
        '1h' => ['minute', 12, 300],
        '24h' => ['hour', 24, 3600],
        '7d' => ['day', 7, 86_400],
        '30d' => ['day', 30, 86_400],
    ];

    /**
     * @return array<string, mixed>
     */
    public function props(?string $tab, ?string $range, ?int $modelId, ?string $per): array
    {
        $tab = in_array($tab, ['configuration', 'monitoring'], true) ? $tab : 'overview';
        $models = AiProviderModel::query()->with(['provider:id,is_enabled', 'healthState'])->orderBy('id')->get();

        return [
            'tab' => $tab,
            'providers' => fn () => $this->providers(),
            'models' => fn () => $models->map(fn (AiProviderModel $model): array => $this->model($model))->all(),
            'availableModels' => fn () => $this->availableModels($models),
            'health' => fn () => $this->health($models),
            'queue' => fn () => $this->queue(),
            'attempts' => fn () => $tab === 'configuration' ? $this->recentAttempts() : [],
            'monitoring' => fn () => $this->monitoring($models, $range, $modelId, $per),
            'limits' => ['timeoutMin' => self::TIMEOUT_MIN, 'timeoutMax' => self::TIMEOUT_MAX],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function providers(): array
    {
        $tests = GenerationAttempt::query()
            ->where('purpose', AttemptPurpose::Test)
            ->join('ai_provider_models', 'ai_provider_models.id', '=', 'generation_attempts.provider_model_id')
            ->orderByDesc('generation_attempts.id')
            ->get(['ai_provider_models.provider_id', 'generation_attempts.outcome', 'generation_attempts.total_ms', 'generation_attempts.started_at'])
            ->unique('provider_id')
            ->keyBy('provider_id');

        return AiProvider::query()->orderBy('priority')->orderBy('id')->get()->map(function (AiProvider $provider) use ($tests): array {
            $test = $tests->get($provider->id);

            return [
                'id' => $provider->id,
                'driver' => $provider->driver,
                'label' => $provider->label,
                'is_enabled' => $provider->is_enabled,
                'priority' => $provider->priority,
                'api_key_hint' => self::hint($provider->credentials['api_key'] ?? null),
                'base_url' => $provider->base_url,
                'last_test' => $test === null ? null : [
                    'ok' => $test->outcome === AttemptOutcome::Completed,
                    'latency_ms' => $test->total_ms === null ? null : (int) $test->total_ms,
                    'at' => CarbonImmutable::parse($test->started_at)->toJSON(),
                ],
            ];
        })->values()->all();
    }

    /** "AIza…3kQ9": enough to tell keys apart, never enough to use one. */
    public static function hint(mixed $key): ?string
    {
        if (! is_string($key) || $key === '') {
            return null;
        }

        return mb_strlen($key) <= 12 ? '••••' : mb_substr($key, 0, 4).'…'.mb_substr($key, -4);
    }

    /**
     * @return array<string, mixed>
     */
    private function model(AiProviderModel $model): array
    {

        return [
            'id' => $model->id,
            'provider_id' => $model->provider_id,
            'model_id' => $model->model_id,
            'label' => $model->label,
            'is_enabled' => $model->is_enabled,
            'user_description' => $model->user_description,
            'default_description' => ModelChoices::defaultDescription($model->model_id),
            'max_concurrency' => $model->max_concurrency,
            'rpm_limit' => $model->rpm_limit,
            'tpm_limit' => $model->tpm_limit,
            'rpd_limit' => $model->rpd_limit,
            'first_token_timeout_s' => $model->first_token_timeout_s,
            'languages' => $model->languages,
            'max_output_tokens' => self::maxOutputTokens($model->model_id),
        ];
    }

    /**
     * Models listed in config/ai.php that have no row yet: shown as "Not set up" until the admin
     * types in their limits (D-045, D-067).
     *
     * @param  EloquentCollection<int, AiProviderModel>  $models
     * @return array<int, array{model_id: string, default_description: string|null, max_output_tokens: int}>
     */
    private function availableModels(EloquentCollection $models): array
    {
        if (! AiProvider::query()->exists()) {
            return [];
        }

        return collect(array_keys((array) config('ai.gemini.models', [])))
            ->map(fn (int|string $id): string => (string) $id)
            ->diff($models->pluck('model_id'))
            ->map(fn (string $id): array => ['model_id' => $id, 'default_description' => ModelChoices::defaultDescription($id), 'max_output_tokens' => self::maxOutputTokens($id)])
            ->values()
            ->all();
    }

    /** Developer config (G-32); ids contain dots, so the list is read whole. */
    private static function maxOutputTokens(string $modelId): int
    {
        $all = (array) config('ai.gemini.models', []);

        return (int) (config('ai.gemini.max_output_tokens') ?: ($all[$modelId]['max_output_tokens'] ?? 0));
    }

    /**
     * @param  EloquentCollection<int, AiProviderModel>  $models
     * @return array<int, array<string, mixed>>
     */
    private function health(EloquentCollection $models): array
    {
        $now = now();
        $minuteStart = $now->copy()->startOfMinute();
        $dayStart = $now->copy()->setTimezone((string) config('ai.quota_day_timezone'))->startOfDay()->setTimezone((string) config('app.timezone'));
        $leases = ProviderLease::query()->where('expires_at', '>', $now)
            ->groupBy('provider_model_id')->selectRaw('provider_model_id, COUNT(*) AS total')->pluck('total', 'provider_model_id');
        $windows = DB::table('provider_usage_windows')
            ->where(fn ($query) => $query->where(fn ($q) => $q->where('window', 'minute')->where('window_start', $minuteStart))
                ->orWhere(fn ($q) => $q->where('window', 'day')->where('window_start', $dayStart)))
            ->get()
            ->groupBy('provider_model_id');
        $recent = GenerationAttempt::query()
            ->where('purpose', AttemptPurpose::User)
            ->where('started_at', '>=', $now->copy()->subHour())
            ->get(['provider_model_id', 'outcome', 'first_token_ms'])
            ->groupBy('provider_model_id');

        return $models->map(function (AiProviderModel $model) use ($leases, $windows, $recent): array {
            $state = $model->healthState;
            $off = ! $model->is_enabled || ! $model->provider->is_enabled;
            $rows = $windows->get($model->id, collect());
            $count = fn (string $window): int => (int) ($rows->firstWhere('window', $window)->requests ?? 0);
            $ended = $recent->get($model->id, collect())->filter(fn (GenerationAttempt $attempt): bool => $attempt->outcome !== null && $attempt->outcome !== AttemptOutcome::Cancelled);

            return [
                'model_id' => $model->id,
                'status' => $off ? HealthStatus::Disabled->value : ($state?->status->value ?? HealthStatus::Healthy->value),
                'since' => ($state === null ? $model->created_at : $state->status_since)?->toJSON(),
                'last_success_at' => $state?->last_success_at?->toJSON(),
                'last_failure_at' => $state?->last_failure_at?->toJSON(),
                'last_observed_at' => $state?->last_observed_at?->toJSON(),
                'cooldown_until' => $state?->status === HealthStatus::CoolingDown ? $state->cooldown_until?->toJSON() : null,
                'active_requests' => (int) ($leases[$model->id] ?? 0),
                'max_concurrency' => $model->max_concurrency,
                'requests_this_minute' => $count('minute'),
                'requests_today' => $count('day'),
                'success_rate_last_hour' => $ended->isEmpty() ? null : round($ended->where('outcome', AttemptOutcome::Completed)->count() / $ended->count(), 3),
                'median_first_token_ms' => self::percentile($ended->pluck('first_token_ms')->filter(fn (mixed $ms): bool => $ms !== null)->map(fn (mixed $ms): int => (int) $ms), 50),
            ];
        })->values()->all();
    }

    /**
     * @return array{active: int, length: int, oldest_wait_s: int|null}
     */
    private function queue(): array
    {
        $oldest = Generation::query()->where('status', GenerationStatus::Queued)->min('queued_at');

        return [
            'active' => Generation::query()->whereIn('status', [GenerationStatus::Processing->value, GenerationStatus::Streaming->value])->count(),
            'length' => Generation::query()->where('status', GenerationStatus::Queued)->count(),
            'oldest_wait_s' => $oldest === null ? null : (int) max(0, CarbonImmutable::parse($oldest)->diffInSeconds(now(), true)),
        ];
    }

    /**
     * Newest calls with metadata only; a successful admin test shows as `test_ok`.
     *
     * @return array<int, array<string, mixed>>
     */
    private function recentAttempts(): array
    {
        return GenerationAttempt::query()
            ->whereNotNull('outcome')
            ->where('outcome', '!=', AttemptOutcome::Cancelled->value)
            ->latest('id')
            ->limit(self::ROWS)
            ->get()
            ->map(fn (GenerationAttempt $attempt): array => [
                'id' => $attempt->id,
                'occurred_at' => $attempt->started_at->toJSON(),
                'generation_id' => $attempt->generation_id,
                'outcome' => $attempt->purpose === AttemptPurpose::Test && $attempt->outcome === AttemptOutcome::Completed ? 'test_ok' : $attempt->outcome?->value,
                'first_token_ms' => $attempt->first_token_ms,
                'total_ms' => (int) $attempt->total_ms,
                'input_tokens' => $attempt->input_tokens,
                'output_tokens' => $attempt->output_tokens,
                'error_class' => $attempt->error_class?->value,
                'http_status' => $attempt->http_status,
            ])->values()->all();
    }

    /**
     * @param  EloquentCollection<int, AiProviderModel>  $models
     * @return array<string, mixed>
     */
    private function monitoring(EloquentCollection $models, ?string $range, ?int $modelId, ?string $per): array
    {
        $range = array_key_exists((string) $range, self::RANGES) ? (string) $range : '24h';
        [$unit, $count, $size] = self::RANGES[$range];

        if ($range === '30d' && $per === 'week') {
            [$unit, $count, $size] = ['week', 5, 7 * 86_400];
        }

        $model = $models->firstWhere('id', $modelId) ?? $models->firstWhere('is_enabled', true) ?? $models->first();

        if ($model === null) {
            return $this->emptyMonitoring($range, $unit);
        }

        // Bars end at the current bar; they start on a multiple of their size (UTC).
        $endBar = intdiv(now()->getTimestamp(), $size) * $size;
        $firstBar = $endBar - ($count - 1) * $size;
        $attempts = GenerationAttempt::query()
            ->where('purpose', AttemptPurpose::User)
            ->where('provider_model_id', $model->id)
            ->where('started_at', '>=', CarbonImmutable::createFromTimestampUTC($firstBar))
            ->whereNotNull('outcome')
            ->where('outcome', '!=', AttemptOutcome::Cancelled->value)
            ->orderBy('started_at')
            ->get();

        $buckets = [];

        for ($i = 0; $i < $count; $i++) {
            $buckets[$firstBar + $i * $size] = ['completed' => 0, 'incomplete' => 0, 'failed' => 0, 'rate_limited' => 0];
        }

        foreach ($attempts as $attempt) {
            $start = intdiv($attempt->started_at->getTimestamp(), $size) * $size;
            $key = match (true) {
                $attempt->error_class === ErrorClass::RateLimit => 'rate_limited',
                default => $attempt->outcome->value ?? 'failed',
            };

            if (isset($buckets[$start][$key])) {
                $buckets[$start][$key]++;
            }
        }

        $total = $attempts->count();
        $failures = $attempts->filter(fn (GenerationAttempt $attempt): bool => $attempt->error_class !== null)
            ->countBy(fn (GenerationAttempt $attempt): string => $attempt->error_class->value);
        $firstTokens = $attempts->pluck('first_token_ms')->filter(fn (mixed $ms): bool => $ms !== null)->map(fn (mixed $ms): int => (int) $ms);
        $totals = $attempts->pluck('total_ms')->filter(fn (mixed $ms): bool => $ms !== null)->map(fn (mixed $ms): int => (int) $ms);

        return [
            'range' => $range,
            'model_id' => $model->id,
            'unit' => $unit,
            'buckets' => collect($buckets)->map(fn (array $bucket, int $start): array => ['start' => CarbonImmutable::createFromTimestampUTC($start)->toJSON(), ...$bucket])->values()->all(),
            'first_token_ms' => ['median' => self::percentile($firstTokens, 50), 'p95' => self::percentile($firstTokens, 95)],
            'total_ms' => ['average' => $totals->isEmpty() ? null : (int) round($totals->avg()), 'p95' => self::percentile($totals, 95)],
            'attempts' => $total,
            'success_rate' => $total === 0 ? null : round($attempts->where('outcome', AttemptOutcome::Completed)->count() / $total, 3),
            'failures' => $failures->map(fn (int $number, string $class): array => ['error_class' => $class, 'count' => $number])->values()->all(),
            'errors' => $this->errors($model, $firstBar),
            'cooldowns' => $this->cooldowns($model, $firstBar),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyMonitoring(string $range, string $unit): array
    {
        return [
            'range' => $range, 'model_id' => 0, 'unit' => $unit, 'buckets' => [],
            'first_token_ms' => ['median' => null, 'p95' => null], 'total_ms' => ['average' => null, 'p95' => null],
            'attempts' => 0, 'success_rate' => null, 'failures' => [], 'errors' => [], 'cooldowns' => [],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function errors(AiProviderModel $model, int $since): array
    {
        return GenerationAttempt::query()
            ->where('purpose', AttemptPurpose::User)
            ->where('provider_model_id', $model->id)
            ->whereNotNull('error_class')
            ->where('started_at', '>=', CarbonImmutable::createFromTimestampUTC($since))
            ->latest('id')
            ->limit(self::ROWS)
            ->get()
            ->map(fn (GenerationAttempt $attempt): array => [
                'id' => $attempt->id,
                'occurred_at' => $attempt->started_at->toJSON(),
                'model_label' => $model->label,
                'error_class' => $attempt->error_class?->value,
                'http_status' => $attempt->http_status,
                'message' => (string) ($attempt->message ?? ''),
                'generation_id' => $attempt->generation_id,
            ])->values()->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function cooldowns(AiProviderModel $model, int $since): array
    {
        $events = ProviderHealthEvent::query()->where('provider_model_id', $model->id)
            ->where('created_at', '>=', CarbonImmutable::createFromTimestampUTC($since))->orderBy('id')->get();

        return $events->where('to_status', HealthStatus::CoolingDown)->map(function (ProviderHealthEvent $event) use ($events, $model): array {
            $recovery = $events->first(fn (ProviderHealthEvent $next): bool => $next->id > $event->id && $next->to_status === HealthStatus::Healthy);

            return [
                'id' => $event->id,
                'model_label' => $model->label,
                'started_at' => $event->created_at->toJSON(),
                'ends_at' => ($event->cooldown_until ?? $event->created_at)->toJSON(),
                'reason' => $event->reason,
                'recovered_by' => $recovery?->reason,
            ];
        })->reverse()->take(self::ROWS)->values()->all();
    }

    /**
     * Nearest-rank percentile; null without data.
     *
     * @param  Collection<int, int>  $values
     */
    private static function percentile(Collection $values, int $percent): ?int
    {
        if ($values->isEmpty()) {
            return null;
        }

        $sorted = $values->sort()->values();

        return (int) $sorted[max(0, (int) ceil($percent / 100 * $sorted->count()) - 1)];
    }
}
