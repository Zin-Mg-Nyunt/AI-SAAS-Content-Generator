<?php

namespace App\Dev\Mock;

use Illuminate\Http\Request;

/**
 * AI Providers (A11): configuration and monitoring. Only a masked key hint is
 * ever sent; no prompt or output text (HLD G-9, C7.5). No provider is called.
 * `?state=idle` previews no traffic. Preview-only.
 */
final class MockAdminProviders
{
    private const array RANGES = ['1h' => ['minute', 12, 300], '24h' => ['hour', 24, 3600], '7d' => ['day', 7, 86_400], '30d' => ['day', 30, 86_400]];

    /**
     * @return array<string, mixed>
     */
    public static function props(Request $request): array
    {
        $idle = $request->query('state') === 'idle';
        $tab = in_array($request->query('tab'), ['configuration', 'monitoring'], true) ? (string) $request->query('tab') : 'overview';
        $models = MockProviders::models();
        $ago = fn (int $seconds): string => gmdate('Y-m-d\TH:i:s\Z', now()->getTimestamp() - $seconds);

        $health = array_map(function (array $row) use ($ago, $idle): array {
            $row['since'] = $ago(7200);
            $row['last_success_at'] = $row['last_success_at'] === null ? null : $ago($idle ? 10_800 : 6 + $row['model_id'] * 60);
            $row['last_failure_at'] = $row['last_failure_at'] === null ? null : $ago(1800);
            $row['last_observed_at'] = $row['last_observed_at'] === null ? null : $ago($idle ? 10_800 : 6);
            $row['cooldown_until'] = $row['status'] === 'cooling_down' ? gmdate('Y-m-d\TH:i:s\Z', now()->getTimestamp() + 90) : null;

            if ($idle) {
                $row = [...$row, 'active_requests' => 0, 'requests_this_minute' => 0, 'success_rate_last_hour' => null, 'median_first_token_ms' => null];
            }

            return $row;
        }, MockProviders::health());

        return [
            'tab' => $tab,
            'providers' => array_map(fn (array $provider): array => [
                ...$provider,
                'last_test' => ['ok' => true, 'latency_ms' => 842, 'at' => $ago(86_400)],
            ], MockProviders::providers()),
            'models' => $models,
            'availableModels' => [['model_id' => 'gemini-preview-not-set-up', 'default_description' => 'Fast. Good for everyday content.', 'max_output_tokens' => 8_192]],
            'health' => $health,
            'queue' => $idle ? ['active' => 0, 'length' => 0, 'oldest_wait_s' => null] : ['active' => 1, 'length' => 1, 'oldest_wait_s' => 4],
            'attempts' => $idle ? [] : self::attempts($ago),
            'monitoring' => self::monitoring($request, $models, $idle),
            'limits' => ['timeoutMin' => 5, 'timeoutMax' => 30],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function attempts(callable $ago): array
    {
        $rows = [
            [40, '01JDGEN0000000000000000090', 'completed', 900, 7200, 412, 286, null, 200],
            [95, '01JDGEN0000000000000000089', 'failed', null, 300, null, null, 'rate_limit', 429],
            [1100, '01JDGEN0000000000000000088', 'incomplete', 1400, 61_000, 688, 8192, 'max_tokens', 200],
            [86_400, null, 'test_ok', 800, 842, 8, 4, null, 200],
        ];

        return array_map(fn (array $row, int $index): array => [
            'id' => 9000 - $index,
            'occurred_at' => $ago($row[0]),
            'generation_id' => $row[1],
            'outcome' => $row[2],
            'first_token_ms' => $row[3],
            'total_ms' => $row[4],
            'input_tokens' => $row[5],
            'output_tokens' => $row[6],
            'error_class' => $row[7],
            'http_status' => $row[8],
        ], $rows, array_keys($rows));
    }

    /**
     * @param  list<array<string, mixed>>  $models
     * @return array<string, mixed>
     */
    private static function monitoring(Request $request, array $models, bool $idle): array
    {
        $range = array_key_exists((string) $request->query('range'), self::RANGES) ? (string) $request->query('range') : '24h';
        $model = collect($models)->firstWhere('id', (int) $request->query('model')) ?? collect($models)->firstWhere('is_enabled', true);
        [$unit, $count, $size] = self::RANGES[$range];

        if ($range === '30d' && $request->query('per') === 'week') {
            [$unit, $count, $size] = ['week', 5, 7 * 86_400];
        }

        $end = intdiv(now()->getTimestamp(), min($size, 86_400)) * min($size, 86_400);
        $scale = match ($unit) {
            'minute' => 1, 'hour' => 8, 'day' => 90, default => 600,
        };
        $buckets = [];

        for ($i = $count - 1; $i >= 0; $i--) {
            $wave = ($i * 7 + $model['id'] * 3) % 6;
            $busy = $idle || ! $model['is_enabled'] ? 0 : ($wave + 1) * $scale;
            $buckets[] = [
                'start' => gmdate('Y-m-d\TH:i:s\Z', $end - $i * $size),
                'completed' => $busy,
                'incomplete' => intdiv($busy, 12),
                'failed' => intdiv($busy, 18),
                'rate_limited' => $i % 9 === 0 ? intdiv($busy, 10) : 0,
            ];
        }

        $attempts = array_sum(array_map(fn (array $b): int => $b['completed'] + $b['incomplete'] + $b['failed'] + $b['rate_limited'], $buckets));
        $completed = array_sum(array_column($buckets, 'completed'));
        $failed = array_sum(array_column($buckets, 'failed'));
        $none = $attempts === 0;

        $classes = ['timeout' => 0.4, 'server' => 0.3, 'empty_output' => 0.2, 'invalid_response' => 0.1, 'auth' => 0.0];
        $failures = [['error_class' => 'rate_limit', 'count' => array_sum(array_column($buckets, 'rate_limited'))]];

        foreach ($classes as $class => $share) {
            $failures[] = ['error_class' => $class, 'count' => (int) floor($failed * $share)];
        }

        $ofModel = fn (array $row): bool => ! $idle && $row['model_label'] === $model['label'];

        return [
            'range' => $range,
            'model_id' => $model['id'],
            'unit' => $unit,
            'buckets' => $buckets,
            'first_token_ms' => ['median' => $none ? null : 1200, 'p95' => $none ? null : 3800],
            'total_ms' => ['average' => $none ? null : 9400, 'p95' => $none ? null : 24_100],
            'attempts' => $attempts,
            'success_rate' => $none ? null : round($completed / $attempts, 3),
            'failures' => $failures,
            'errors' => array_values(array_filter(MockClock::shift(MockProviders::errors(), ['occurred_at']), $ofModel)),
            'cooldowns' => array_values(array_filter(MockClock::shift(MockProviders::cooldowns(), ['started_at', 'ends_at']), $ofModel)),
        ];
    }
}
