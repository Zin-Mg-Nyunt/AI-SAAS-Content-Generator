<?php

namespace App\Dev\Mock;

use Illuminate\Http\Request;

/**
 * Admin Users and User Detail (A9). Metadata only: no prompt, title or
 * generated text (HLD G-9). `?state=empty` previews no results. Preview-only.
 */
final class MockAdminUsers
{
    private const int PER_PAGE = 20;

    private const array STATUSES = ['active', 'suspended', 'unverified'];

    private const array TABS = ['overview', 'content', 'credits', 'activity', 'actions'];

    /**
     * @return array<string, mixed>
     */
    public static function listProps(Request $request): array
    {
        $all = $request->query('state') === 'empty' ? [] : MockAdmin::users();
        $q = trim((string) $request->query('q', '')) ?: null;
        $status = in_array($request->query('status'), self::STATUSES, true) ? (string) $request->query('status') : null;

        $matching = array_values(array_filter($all, fn (array $user): bool => ($status === null || $user['status'] === $status)
            && ($q === null || str_contains(mb_strtolower($user['name'].' '.$user['email']), mb_strtolower($q)))));

        return [
            'filters' => ['q' => $q, 'status' => $status],
            'users' => MockPaginator::paginate($matching, $request, self::PER_PAGE),
            'total' => count($all),
        ];
    }

    /**
     * @return array<string, mixed>|null null for an unknown id
     */
    public static function detailProps(Request $request, int $id): ?array
    {
        $row = collect(MockAdmin::users())->firstWhere('id', $id);

        if ($row === null) {
            return null;
        }

        $date = fn (string $key): ?string => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) ? (string) $request->query($key) : null;
        $filters = [
            'tab' => in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'overview',
            'status' => (string) $request->query('status') ?: null,
            'type' => (string) $request->query('type') ?: null,
            'from' => $date('from'),
            'to' => $date('to'),
        ];

        $hasHistory = $row['generations_count'] > 0;

        $generations = array_values(array_filter($hasHistory ? self::generations() : [], function (array $generation) use ($filters): bool {
            $day = substr($generation['created_at'], 0, 10);

            return ($filters['status'] === null || $generation['status'] === $filters['status'])
                && ($filters['from'] === null || $day >= $filters['from'])
                && ($filters['to'] === null || $day <= $filters['to']);
        }));

        $transactions = array_values(array_filter(
            self::transactions($row),
            fn (array $entry): bool => $filters['type'] === null || $entry['type'] === $filters['type'],
        ));

        return [
            'user' => self::detail($row),
            'filters' => $filters,
            'generations' => MockPaginator::paginate($generations, $request, self::PER_PAGE),
            'transactions' => MockPaginator::paginate($transactions, $request, self::PER_PAGE),
            'activity' => self::activity($row),
            'actions' => array_values(array_filter(
                MockAdmin::activityLogs(),
                fn (array $log): bool => $log['target_type'] === 'user' && $log['target_id'] === $id,
            )),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function detail(array $row): array
    {
        $verified = $row['status'] !== 'unverified';
        $suspensions = MockAdmin::suspensions($row['id']);

        if ($row['status'] === 'suspended') {
            $current = [
                'id' => 40,
                'type' => $row['suspended_until'] === null ? 'permanent' : 'temporary',
                'starts_at' => gmdate('Y-m-d\TH:i:s\Z', now()->getTimestamp() - 2 * 86_400),
                'ends_at' => $row['suspended_until'],
                'reason' => 'Repeated scripted generation requests from several IPs.',
                'admin_name' => 'Kyaw Min',
                'ended_at' => null,
                'end_reason' => null,
            ];
            // The current suspension, then only the ended ones.
            $suspensions = [$current, ...array_values(array_filter($suspensions, fn (array $s): bool => $s['ended_at'] !== null))];
        }

        $reserved = $row['id'] === 101 ? 1 : 0;

        return [
            ...$row,
            'email_verified' => $verified,
            'balance' => $row['available_credits'] + $reserved,
            'reserved' => $reserved,
            'purchased_credits' => $row['generations_count'] > 20 ? 150 : 0,
            'paid_payments' => $row['generations_count'] > 20 ? 1 : 0,
            'failed_payments' => $row['generations_count'] > 20 ? 1 : 0,
            'incomplete_count' => intdiv($row['generations_count'], 30),
            'failed_count' => intdiv($row['generations_count'], 45),
            'custom_tones_count' => $row['generations_count'] > 20 ? 3 : 0,
            'signup_bonus_at' => $verified ? $row['created_at'] : null,
            'last_login' => $verified ? ['at' => '2026-11-24T09:02:00Z', 'ip' => '103.25.12.40'] : null,
            'theme' => 'dark',
            'has_active_generation' => $row['id'] === 101,
            'suspensions' => $suspensions,
        ];
    }

    /**
     * The sample metadata, repeated into the past so the tab has two pages.
     *
     * @return list<array<string, mixed>>
     */
    private static function generations(): array
    {
        $rows = [];

        for ($round = 0; $round < 3; $round++) {
            foreach (MockAdmin::generationMeta() as $index => $generation) {
                $shift = fn (?string $time): ?string => $time === null ? null : gmdate('Y-m-d\TH:i:s\Z', strtotime($time) - $round * 19 * 86_400);

                $rows[] = [
                    ...$generation,
                    'id' => substr($generation['id'], 0, -4).str_pad((string) (900 - $round * 20 - $index), 4, '0', STR_PAD_LEFT),
                    'content_id' => $generation['content_id'] === null ? null : substr($generation['content_id'], 0, -4).(string) (9900 - $round * 20 - $index),
                    'created_at' => $shift($generation['created_at']),
                    'completed_at' => $shift($generation['completed_at']),
                    'custom_tone' => $generation['tone_name'] === 'Shwe Café voice',
                    'template_deleted' => $generation['template_name'] === 'Facebook Ad Copy',
                ];
            }
        }

        return MockClock::shift($rows, ['created_at', 'completed_at']);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<array<string, mixed>>
     */
    private static function transactions(array $row): array
    {
        if ($row['status'] === 'unverified') {
            return [];
        }

        $balance = $row['available_credits'];
        $generation = fn (int $back): string => 'Generation #'.substr((string) (self::generations()[$back]['id'] ?? ''), -6);
        $entry = fn (string $key, string $at, string $type, string $reference, int $credits, ?int $after, ?array $payment = null): array => [
            'key' => $key, 'created_at' => $at, 'type' => $type, 'reference' => $reference,
            'credits' => $credits, 'balance_after' => $after, 'payment' => $payment,
        ];

        $entries = [];

        if ($row['generations_count'] > 0) {
            $entries[] = $entry('ledger:5', '2026-11-22T12:20:00Z', 'generation', $generation(0), -1, $balance);
            $entries[] = $entry('ledger:4', '2026-11-18T03:12:00Z', 'admin_adjustment', 'Correction (−) · duplicate bonus · by Kyaw Min', -20, $balance + 1);
        }

        if ($row['generations_count'] > 20) {
            $entries[] = $entry('ledger:3', '2026-10-10T07:30:00Z', 'purchase', 'Standard · 150 credits', 150, $balance + 21, ['status' => 'paid', 'amount_cents' => 999]);
            $entries[] = $entry('payment:2', '2026-10-09T14:02:00Z', 'purchase', 'Business · 400 credits', 0, null, ['status' => 'failed', 'amount_cents' => 1999]);
        }

        $entries[] = $entry('ledger:1', $row['created_at'], 'signup_bonus', 'Email verified', 20, 20);

        return $entries;
    }

    /**
     * Logins and logouts plus suspensions, newest first.
     *
     * @param  array<string, mixed>  $row
     * @return list<array<string, mixed>>
     */
    private static function activity(array $row): array
    {
        if ($row['status'] === 'unverified') {
            return [];
        }

        $events = array_map(fn (array $event): array => [
            'key' => 'login:'.$event['id'],
            'created_at' => $event['created_at'],
            'event' => $event['type'] === 'google' ? 'login' : $event['type'],
            'method' => match ($event['type']) {
                'google' => 'google',
                'logout' => null,
                default => 'password',
            },
            'ip' => $event['ip'],
            'detail' => $event['user_agent'],
        ], MockAdmin::loginEvents());

        foreach (self::detail($row)['suspensions'] as $suspension) {
            $events[] = ['key' => 'suspension:'.$suspension['id'], 'created_at' => $suspension['starts_at'], 'event' => 'suspended', 'method' => null, 'ip' => null, 'detail' => 'by admin · sessions revoked'];

            if ($suspension['ended_at'] !== null) {
                $events[] = ['key' => 'ended:'.$suspension['id'], 'created_at' => $suspension['ended_at'], 'event' => 'suspension_ended', 'method' => null, 'ip' => null, 'detail' => (string) $suspension['end_reason']];
            }
        }

        usort($events, fn (array $a, array $b): int => strcmp($b['created_at'], $a['created_at']));

        return $events;
    }
}
