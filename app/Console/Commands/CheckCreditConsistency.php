<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Daily check that every wallet balance equals the sum of its ledger rows and every `reserved`
 * equals the sum of its open reservations (HLD C3). Grouped queries, no rows loaded per user
 * (D-038). A mismatch is logged as critical; the error_logs table and alerts come in phases 10-11.
 */
#[Signature('app:check-credit-consistency')]
#[Description('Verify that every wallet balance matches its credit ledger (HLD C3)')]
class CheckCreditConsistency extends Command
{
    public function handle(): int
    {
        $ledger = DB::table('credit_transactions')
            ->select('user_id', DB::raw('SUM(amount) AS total'))
            ->groupBy('user_id');

        $mismatches = DB::table('wallets')
            ->leftJoinSub($ledger, 'ledger', 'ledger.user_id', '=', 'wallets.user_id')
            ->whereRaw('wallets.balance <> COALESCE(ledger.total, 0)')
            ->orderBy('wallets.user_id')
            ->limit(100)
            ->get(['wallets.user_id', 'wallets.balance', DB::raw('COALESCE(ledger.total, 0) AS ledger_total')]);

        $open = DB::table('credit_reservations')
            ->where('status', 'reserved')
            ->select('user_id', DB::raw('SUM(amount) AS total'))
            ->groupBy('user_id');

        $reserved = DB::table('wallets')
            ->leftJoinSub($open, 'open_reservations', 'open_reservations.user_id', '=', 'wallets.user_id')
            ->whereRaw('wallets.reserved <> COALESCE(open_reservations.total, 0)')
            ->orderBy('wallets.user_id')
            ->limit(100)
            ->get(['wallets.user_id', 'wallets.reserved', DB::raw('COALESCE(open_reservations.total, 0) AS open_total')]);

        $orphans = DB::table('credit_transactions')
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('wallets')->whereColumn('wallets.user_id', 'credit_transactions.user_id'))
            ->distinct()
            ->limit(100)
            ->pluck('user_id');

        if ($mismatches->isEmpty() && $reserved->isEmpty() && $orphans->isEmpty()) {
            $this->components->info('All wallet balances match the ledger and all reserved credits match open reservations.');

            return self::SUCCESS;
        }

        Log::critical('Credit ledger mismatch', [
            'wallets' => $mismatches->map(fn (object $row): array => [
                'user_id' => (int) $row->user_id,
                'balance' => (int) $row->balance,
                'ledger_total' => (int) $row->ledger_total,
            ])->all(),
            'reserved' => $reserved->map(fn (object $row): array => [
                'user_id' => (int) $row->user_id,
                'reserved' => (int) $row->reserved,
                'open_reservations' => (int) $row->open_total,
            ])->all(),
            'ledger_users_without_wallet' => $orphans->map(fn ($id): int => (int) $id)->all(),
        ]);

        $this->components->error(($mismatches->count() + $reserved->count() + $orphans->count()).' account(s) do not match the ledger or their reservations (logged as critical).');

        return self::FAILURE;
    }
}
