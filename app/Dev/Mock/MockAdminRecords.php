<?php

namespace App\Dev\Mock;

use Illuminate\Http\Request;

/**
 * Admin Transactions and Activity Logs (A11): read-only records, no prompts or
 * generated text (HLD G-9), secrets redacted. `?state=empty` previews none.
 * Preview-only.
 */
final class MockAdminRecords
{
    private const int PER_PAGE = 20;

    /**
     * @return array<string, mixed>
     */
    public static function transactionsProps(Request $request): array
    {
        $empty = $request->query('state') === 'empty';
        $filters = [
            'tab' => $request->query('tab') === 'payments' ? 'payments' : 'ledger',
            'q' => trim((string) $request->query('q', '')) ?: null,
            'type' => (string) $request->query('type') ?: null,
            'status' => (string) $request->query('status') ?: null,
            'from' => self::day($request, 'from'),
            'to' => self::day($request, 'to'),
        ];
        $emails = array_column(MockAdmin::users(), 'email', 'id');

        $ledger = MockBilling::adminLedger();
        array_unshift($ledger, [
            'id' => 5100, 'user_id' => 108, 'user_label' => 'Deleted user (#108)', 'type' => 'account_deletion_forfeit',
            'amount' => -12, 'balance_before' => 12, 'balance_after' => 0, 'reference_type' => null, 'reference_id' => null,
            'admin_name' => null, 'reason' => null, 'created_at' => '2026-11-01T11:15:00Z',
        ]);
        usort($ledger, fn (array $a, array $b): int => strcmp($b['created_at'], $a['created_at']));
        $ledger = MockClock::shift($ledger, ['created_at']);
        $payments = MockClock::shift(MockBilling::adminPayments(), ['created_at']);

        $ledger = array_values(array_filter($empty ? [] : $ledger, fn (array $row): bool => self::inRange($row['created_at'], $filters)
            && ($filters['type'] === null || $row['type'] === $filters['type'])
            && ($filters['q'] === null || str_contains(mb_strtolower($row['user_label'].' '.($emails[$row['user_id']] ?? '')), mb_strtolower($filters['q'])))));
        $payments = array_values(array_filter($empty ? [] : $payments, fn (array $row): bool => self::inRange($row['created_at'], $filters)
            && ($filters['status'] === null || $row['status'] === $filters['status'])));

        return [
            'filters' => $filters,
            'ledger' => MockPaginator::paginate($ledger, $request, self::PER_PAGE),
            'payments' => MockPaginator::paginate($payments, $request, self::PER_PAGE),
            'deletedUserIds' => [108],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function logsProps(Request $request): array
    {
        $empty = $request->query('state') === 'empty';
        $value = fn (string $key): ?string => (string) $request->query($key) ?: null;
        $filters = [
            'tab' => $request->query('tab') === 'errors' ? 'errors' : 'activity',
            'admin' => $value('admin'),
            'action' => $value('action'),
            'target' => $value('target'),
            'level' => $value('level'),
            'category' => $value('category'),
            'critical' => $request->boolean('critical'),
            'from' => self::day($request, 'from'),
            'to' => self::day($request, 'to'),
        ];

        $all = MockAdmin::activityLogs();
        // A template change, so a multi-line before/after can be seen.
        $all[] = [
            'id' => 401, 'admin_name' => 'Su Su Hlaing', 'action' => 'template.updated', 'target_type' => 'template',
            'target_id' => 14, 'target_label' => 'Template #14 Facebook Ad Copy',
            'before' => ['system_prompt' => 'Keep primary text under 150 characters.', 'sort_order' => 4],
            'after' => ['system_prompt' => "Keep primary text under 125 characters.\nNever promise results or guarantees.", 'sort_order' => 2],
            'ip' => '103.25.12.44', 'created_at' => '2026-11-23T16:58:00Z',
        ];
        usort($all, fn (array $a, array $b): int => strcmp($b['created_at'], $a['created_at']));
        $all = MockClock::shift($all, ['created_at']);

        $logs = array_values(array_filter($empty ? [] : $all, fn (array $log): bool => self::inRange($log['created_at'], $filters)
            && ($filters['admin'] === null || $log['admin_name'] === $filters['admin'])
            && ($filters['action'] === null || $log['action'] === $filters['action'])
            && ($filters['target'] === null || $log['target_type'] === $filters['target'])));

        $errors = MockAdmin::errorGroups();
        usort($errors, fn (array $a, array $b): int => strcmp($b['last_seen'], $a['last_seen']));
        $errors = MockClock::shift($errors, ['last_seen', 'first_seen']);
        $errors = array_values(array_filter($empty ? [] : $errors, fn (array $error): bool => self::inRange($error['last_seen'], $filters)
            && ($filters['level'] === null || $error['level'] === $filters['level'])
            && ($filters['category'] === null || $error['category'] === $filters['category'])
            && (! $filters['critical'] || $error['level'] === 'critical')));

        $unique = function (string $key) use ($all): array {
            $values = array_values(array_unique(array_column($all, $key)));
            sort($values);

            return $values;
        };

        return [
            'filters' => $filters,
            'logs' => MockPaginator::paginate($logs, $request, self::PER_PAGE),
            'errors' => MockPaginator::paginate($errors, $request, self::PER_PAGE),
            'options' => ['admins' => $unique('admin_name'), 'actions' => $unique('action'), 'targets' => $unique('target_type')],
        ];
    }

    private static function day(Request $request, string $key): ?string
    {
        $value = (string) $request->query($key);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private static function inRange(string $time, array $filters): bool
    {
        $day = substr($time, 0, 10);

        return ($filters['from'] === null || $day >= $filters['from'])
            && ($filters['to'] === null || $day <= $filters['to']);
    }
}
