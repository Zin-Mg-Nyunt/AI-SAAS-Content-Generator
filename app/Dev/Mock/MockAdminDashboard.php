<?php

namespace App\Dev\Mock;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Admin Dashboard preview (shape: AdminDashboardPageProps in
 * resources/js/types/pages/admin.ts; HLD A7). Counts and the usage chart are
 * generated deterministically per bucket, so a range always shows the same
 * numbers. Nothing contains prompts or generated text (G-9).
 * States: default; `idle` = no recent traffic; `empty` = a new installation.
 * Preview-only.
 */
final class MockAdminDashboard
{
    public const array RANGES = ['today', '7d', '30d', 'month', 'year', 'custom'];

    public const string DEFAULT_RANGE = '30d';

    /**
     * @return array<string, mixed>
     */
    public static function props(Request $request): array
    {
        $state = (string) $request->query('state', 'default');
        $empty = $state === 'empty';
        [$range, $from, $to] = self::range($request);
        $unit = $from->isSameDay($to) ? 'hour' : 'day';
        $buckets = self::buckets($from, $to, $unit, $empty);

        $totals = ['completed' => 0, 'incomplete' => 0, 'failed' => 0];

        foreach ($buckets as $bucket) {
            foreach ($bucket['models'] as $counts) {
                foreach ($totals as $key => $value) {
                    $totals[$key] = $value + $counts[$key];
                }
            }
        }

        $payments = $empty ? [] : self::payments($from, $to);
        $days = (int) $from->diffInDays($to) + 1;
        // Illustrative sales figures that grow with the length of the range.
        $sold = $empty ? 0 : $days * 620;

        return [
            'filters' => ['range' => $range, 'from' => $from->toDateString(), 'to' => $to->toDateString()],
            'stats' => [
                'total_users' => $empty ? 1 : 1284,
                'new_users' => $empty ? 0 : min(1284, $days * 3),
                'active_users' => $empty ? 1 : 1271,
                'suspended_users' => $empty ? 0 : 13,
                'generations' => $totals,
                'credits_sold' => $sold,
                'revenue_cents' => (int) round($sold * 6.7),
            ],
            'usage' => [
                'unit' => $unit,
                'models' => array_map(
                    fn (array $model): array => ['id' => $model['model_id'], 'label' => $model['model_id']],
                    MockProviders::models(),
                ),
                'buckets' => $buckets,
            ],
            'payments' => $payments,
            'ops' => self::ops($state),
        ];
    }

    /**
     * The widgets refreshed every 15 s (HLD A7): only this prop is reloaded.
     *
     * @return array<string, mixed>
     */
    private static function ops(string $state): array
    {
        $empty = $state === 'empty';
        $idle = $state === 'idle' || $empty;
        $health = collect(MockProviders::health())->keyBy('model_id');

        $tiles = array_map(function (array $model) use ($health, $idle): array {
            $now = now()->getTimestamp();
            $row = $health[$model['id']];

            return [
                'model_id' => $model['model_id'],
                'is_active_model' => $model['is_active_for_generation'],
                'status' => $idle && $row['status'] !== 'disabled' ? 'healthy' : $row['status'],
                'last_observed_at' => gmdate('Y-m-d\TH:i:s\Z', $now - match (true) {
                    // A disabled model gets no traffic: its last observation is old.
                    $row['status'] === 'disabled' => 20 * 86_400,
                    $idle => 3 * 3600,
                    default => 6,
                }),
                'success_rate_last_hour' => $idle ? null : $row['success_rate_last_hour'],
                'median_first_token_ms' => $idle ? null : $row['median_first_token_ms'],
                'active_requests' => $idle ? 0 : $row['active_requests'],
                'max_concurrency' => $row['max_concurrency'],
            ];
        }, MockProviders::models());

        usort($tiles, fn (array $a, array $b): int => (int) $b['is_active_model'] <=> (int) $a['is_active_model']);

        $activities = $empty ? [] : array_slice(MockClock::shift(MockAdmin::activityLogs(), ['created_at'], 540), 0, 10);
        $messages = $empty ? [] : MockAdminMessages::all();

        return [
            'health' => $tiles,
            'active_generations' => $idle ? 0 : 1,
            'queue_length' => $idle ? 0 : 1,
            'activities' => array_map(fn (array $log): array => [
                'id' => $log['id'],
                'admin_name' => $log['admin_name'],
                'action' => $log['action'],
                'target_label' => $log['target_label'],
                'created_at' => $log['created_at'],
            ], $activities),
            'messages' => array_map(fn (array $message): array => [
                'id' => $message['id'],
                'name' => $message['name'],
                'subject' => $message['subject'],
                'status' => $message['status'],
                'created_at' => $message['created_at'],
            ], array_slice($messages, 0, 5)),
            'new_messages' => count(array_filter($messages, fn (array $message): bool => $message['status'] === 'new')),
        ];
    }

    /**
     * @return array{0: string, 1: CarbonImmutable, 2: CarbonImmutable}
     */
    private static function range(Request $request): array
    {
        $range = in_array($request->query('range'), self::RANGES, true) ? (string) $request->query('range') : self::DEFAULT_RANGE;
        $today = CarbonImmutable::now()->startOfDay();
        $day = function (string $key) use ($request): ?CarbonImmutable {
            $value = $request->query($key);

            return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? CarbonImmutable::parse($value)->startOfDay() : null;
        };

        if ($range === 'custom') {
            $from = $day('from');
            $to = $day('to') ?? $today;

            // A custom range needs a valid start; at most one year is charted.
            if ($from !== null && $from->lte($to)) {
                return ['custom', $from->max($to->copy()->subDays(365)), $to];
            }

            $range = self::DEFAULT_RANGE;
        }

        $from = match ($range) {
            'today' => $today,
            '7d' => $today->subDays(6),
            'month' => $today->startOfMonth(),
            'year' => $today->startOfYear(),
            default => $today->subDays(29),
        };

        return [$range, $from, $today];
    }

    /**
     * @return list<array{start: string, models: array<string, array{completed: int, incomplete: int, failed: int}>}>
     */
    private static function buckets(CarbonImmutable $from, CarbonImmutable $to, string $unit, bool $empty): array
    {
        $buckets = [];
        $end = $unit === 'hour' ? $from->endOfDay()->min(CarbonImmutable::now()) : $to;

        for ($at = $from; $at->lte($end); $at = $unit === 'hour' ? $at->addHour() : $at->addDay()) {
            $seed = crc32($at->toIso8601String());
            $base = $empty ? 0 : ($unit === 'hour' ? 6 + $seed % 18 : 220 + $seed % 240);
            $lite = intdiv($base, 12);

            $buckets[] = [
                'start' => $at->toIso8601ZuluString(),
                'models' => [
                    'gemini-2.5-flash' => ['completed' => $base - $lite, 'incomplete' => intdiv($base, 40), 'failed' => $seed % 7 === 0 ? intdiv($base, 20) : intdiv($base, 90)],
                    'gemini-2.5-flash-lite' => ['completed' => $lite, 'incomplete' => 0, 'failed' => 0],
                ],
            ];
        }

        return $buckets;
    }

    /**
     * Last 10 payments inside the range.
     *
     * @return list<array<string, mixed>>
     */
    private static function payments(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = array_filter(
            MockClock::shift(MockBilling::adminPayments(), ['created_at']),
            fn (array $row): bool => substr($row['created_at'], 0, 10) >= $from->toDateString()
                && substr($row['created_at'], 0, 10) <= $to->toDateString(),
        );

        return array_map(fn (array $row): array => [
            'id' => $row['id'],
            'user_label' => $row['user_label'],
            'package_name' => $row['package_name'],
            'amount_cents' => $row['amount_cents'],
            'currency' => $row['currency'],
            'status' => $row['status'],
            'created_at' => $row['created_at'],
        ], array_slice(array_values($rows), 0, 10));
    }
}
