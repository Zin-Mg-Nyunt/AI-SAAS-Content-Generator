<?php

namespace App\Dev\Mock;

/**
 * Mock wallet, packages, transaction history and admin financial records
 * (shapes: resources/js/types/billing.ts). Money is integer cents. Preview-only.
 */
final class MockBilling
{
    /**
     * Balance for the "user" persona: 37 balance, nothing reserved, 37 available
     * (CreditBalance; matches the shell chip and the transaction history).
     *
     * @return array{balance: int, reserved: int, available: int}
     */
    public static function balance(): array
    {
        return ['balance' => 37, 'reserved' => 0, 'available' => 37];
    }

    /**
     * Active packages as users see them (CreditPackage[]); HLD A8 portfolio pricing.
     *
     * @return list<array<string, mixed>>
     */
    public static function packages(): array
    {
        return [
            ['id' => 1, 'name' => 'Starter', 'credits' => 50, 'price_cents' => 499, 'currency' => 'usd', 'is_highlighted' => false],
            ['id' => 2, 'name' => 'Standard', 'credits' => 150, 'price_cents' => 999, 'currency' => 'usd', 'is_highlighted' => true],
            ['id' => 3, 'name' => 'Business', 'credits' => 400, 'price_cents' => 1999, 'currency' => 'usd', 'is_highlighted' => false],
        ];
    }

    /**
     * Admin view, including an inactive and a soft-deleted package (AdminCreditPackage[]).
     *
     * @return list<array<string, mixed>>
     */
    public static function adminPackages(): array
    {
        $counts = [1 => 41, 2 => 66, 3 => 18];

        $packages = array_map(fn (array $package): array => [
            ...$package,
            'is_active' => true,
            'sort_order' => $package['id'],
            'payments_count' => $counts[$package['id']],
            'deleted_at' => null,
        ], self::packages());

        $packages[] = ['id' => 4, 'name' => 'Agency', 'credits' => 1000, 'price_cents' => 3999, 'currency' => 'usd', 'is_highlighted' => false, 'is_active' => false, 'sort_order' => 4, 'payments_count' => 0, 'deleted_at' => null];
        $packages[] = ['id' => 5, 'name' => 'Trial', 'credits' => 10, 'price_cents' => 99, 'currency' => 'usd', 'is_highlighted' => false, 'is_active' => false, 'sort_order' => 5, 'payments_count' => 3, 'deleted_at' => '2026-10-02T04:00:00Z'];

        return $packages;
    }

    /**
     * Unified history for the "user" persona, newest first (UserTransactionRow[]).
     * Balances run from the signup bonus up to the current 37-credit balance.
     *
     * @return list<array<string, mixed>>
     */
    public static function userTransactions(): array
    {
        $contentIds = array_column(MockContent::items(), 'id');
        $contentTitles = array_column(MockContent::items(), 'title', 'id');

        /** Oldest first: [type, credits, description|null, amount_cents, payment status]. */
        $events = [['signup_bonus', 20, 'Signup bonus', null, null]];

        for ($i = 0; $i < 18; $i++) {
            $events[] = ['generation', -1, null, null, null];
        }

        $events[] = ['purchase', 50, 'Starter · 50 credits', 499, 'paid'];
        $events[] = ['purchase', 0, 'Standard · 150 credits', 999, 'failed'];

        for ($i = 0; $i < 9; $i++) {
            $events[] = ['generation', -1, null, null, null];
        }

        $events[] = ['admin_adjustment', 3, 'Compensation: generations failed during an outage', null, null];
        $events[] = ['generation_cancelled', -1, 'Cancelled generation (output had started)', null, null];

        for ($i = 0; $i < 8; $i++) {
            $events[] = ['generation', -1, null, null, null];
        }

        $events[] = ['purchase', 0, 'Business · 400 credits', 1999, 'pending'];

        $rows = [];
        $balance = 0;
        $generationIndex = 0;
        $start = strtotime('2026-09-02T08:00:00Z');

        foreach ($events as $position => [$type, $credits, $description, $amount, $status]) {
            $isLedgerRow = $status === null || $status === 'paid';
            $balance += $isLedgerRow ? $credits : 0;
            $contentId = null;
            $contentDeleted = false;

            if ($type === 'generation') {
                /** Two early generations had their content deleted later. */
                $contentDeleted = in_array($generationIndex, [3, 11], true);
                $contentId = $contentDeleted ? null : $contentIds[$generationIndex % count($contentIds)];
                $description = $contentDeleted ? 'Content deleted' : $contentTitles[$contentId];
                $generationIndex++;
            }

            $rows[] = [
                'key' => ($isLedgerRow ? 'ledger:' : 'payment:').($position + 1),
                'created_at' => gmdate('Y-m-d\TH:i:s\Z', $start + $position * 180_000),
                'type' => $type,
                'description' => $description,
                'credits' => $isLedgerRow ? $credits : 0,
                'balance_after' => $isLedgerRow ? $balance : null,
                'amount_cents' => $amount,
                'currency' => $amount === null ? null : 'usd',
                'payment_status' => $status,
                'content_id' => $contentId,
                'content_deleted' => $contentDeleted,
            ];
        }

        return array_reverse($rows);
    }

    /**
     * Admin Transactions → Credit Ledger, newest first (AdminLedgerEntry[]).
     *
     * @return list<array<string, mixed>>
     */
    public static function adminLedger(): array
    {
        $users = [
            [101, 'Thiri Aung (#101)'],
            [102, 'Htet Naing (#102)'],
            [104, 'Nandar Win (#104)'],
            [105, 'Aung Ko Ko (#105)'],
        ];

        $entries = [];
        $balances = [101 => 0, 102 => 0, 104 => 0, 105 => 0];
        $start = strtotime('2026-10-01T02:00:00Z');

        for ($i = 0; $i < 36; $i++) {
            [$userId, $label] = $users[$i % 4];

            [$type, $amount, $reference, $admin, $reason] = match (true) {
                $i < 4 => ['signup_bonus', 20, null, null, null],
                $i % 9 === 0 => ['purchase', 150, 'payment', null, null],
                $i === 22 => ['admin_adjustment', 5, null, 'Kyaw Min', 'Compensation: duplicate failures on 14 Nov'],
                $i === 29 => ['admin_adjustment', -2, null, 'Su Su Hlaing', 'Correction: test credits added by mistake'],
                default => ['generation', -1, 'generation', null, null],
            };

            $before = $balances[$userId];
            $balances[$userId] += $amount;

            $entries[] = [
                'id' => 5000 + $i,
                'user_id' => $userId,
                'user_label' => $label,
                'type' => $type,
                'amount' => $amount,
                'balance_before' => $before,
                'balance_after' => $balances[$userId],
                'reference_type' => $reference,
                'reference_id' => $reference === null ? null : ($reference === 'payment' ? (string) (900 + $i) : '01JDGEN'.str_pad((string) $i, 19, '0', STR_PAD_LEFT)),
                'admin_name' => $admin,
                'reason' => $reason,
                'created_at' => gmdate('Y-m-d\TH:i:s\Z', $start + $i * 61_200),
            ];
        }

        return array_reverse($entries);
    }

    /**
     * Admin Transactions → Payments, newest first (AdminPayment[]).
     *
     * @return list<array<string, mixed>>
     */
    public static function adminPayments(): array
    {
        $rows = [
            [101, 'Thiri Aung (#101)', 'Business', 400, 1999, 'pending', null, '2026-11-24T08:02:00Z'],
            [102, 'Htet Naing (#102)', 'Standard', 150, 999, 'paid', 'granted', '2026-11-23T14:40:00Z'],
            [104, 'Nandar Win (#104)', 'Starter', 50, 499, 'paid', 'granted', '2026-11-22T09:12:00Z'],
            [108, 'Deleted user (#108)', 'Standard', 150, 999, 'paid', 'not_granted_account_deleted', '2026-11-21T05:30:00Z'],
            [105, 'Aung Ko Ko (#105)', 'Business', 400, 1999, 'paid', 'granted', '2026-11-19T11:05:00Z'],
            [101, 'Thiri Aung (#101)', 'Standard', 150, 999, 'failed', null, '2026-11-15T03:20:00Z'],
            [106, 'Ei Mon (#106)', 'Starter', 50, 499, 'paid', 'granted', '2026-11-12T16:45:00Z'],
            [102, 'Htet Naing (#102)', 'Starter', 50, 499, 'failed', null, '2026-11-09T07:00:00Z'],
            [101, 'Thiri Aung (#101)', 'Starter', 50, 499, 'paid', 'granted', '2026-11-02T10:10:00Z'],
            [107, 'Zaw Lin Htut (#107)', 'Standard', 150, 999, 'paid', 'granted', '2026-10-28T13:25:00Z'],
            [104, 'Nandar Win (#104)', 'Business', 400, 1999, 'paid', 'granted', '2026-10-20T06:50:00Z'],
            [106, 'Ei Mon (#106)', 'Standard', 150, 999, 'pending', null, '2026-10-14T02:15:00Z'],
        ];

        return array_map(fn (array $row, int $index): array => [
            'id' => 950 - $index,
            'user_id' => $row[0],
            'user_label' => $row[1],
            'package_name' => $row[2],
            'credits' => $row[3],
            'amount_cents' => $row[4],
            'currency' => 'usd',
            'status' => $row[5],
            'stripe_session_id' => 'cs_test_a1'.strtoupper(substr(md5((string) $index), 0, 22)),
            'stripe_payment_intent_id' => $row[5] === 'paid' ? 'pi_3Q'.strtoupper(substr(md5('pi'.$index), 0, 20)) : null,
            'livemode' => false,
            'credit_outcome' => $row[5] === 'paid' ? $row[6] : null,
            'paid_at' => $row[5] === 'paid' ? $row[7] : null,
            'stripe_paid_detected_at' => $index === 11 ? '2026-10-14T03:00:00Z' : null,
            'created_at' => $row[7],
        ], $rows, array_keys($rows));
    }
}
