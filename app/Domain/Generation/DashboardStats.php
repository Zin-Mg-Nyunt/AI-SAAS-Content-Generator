<?php

namespace App\Domain\Generation;

use App\Domain\Billing\Enums\CreditTransactionType;
use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Billing\Models\Wallet;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use App\Models\User;
use Carbon\CarbonImmutable;

/** The Dashboard's stat cards (HLD A6 U1). The browser never computes credits. */
class DashboardStats
{
    /**
     * The month is the UTC calendar month. Credits used are the generation debits in the ledger,
     * including a confirmed cancel that was charged (D-028).
     *
     * @return array{available_credits: int, reserved_credits: int, total_generations: int, credits_used_this_month: int, month_label: string}
     */
    public function for(User $user): array
    {
        $wallet = Wallet::query()->find($user->getKey());
        $month = CarbonImmutable::now('UTC')->startOfMonth();

        $used = (int) CreditTransaction::query()
            ->where('user_id', $user->getKey())
            ->whereIn('type', [CreditTransactionType::Generation, CreditTransactionType::GenerationCancelled])
            ->where('created_at', '>=', $month)
            ->sum('amount');

        return [
            'available_credits' => ($wallet->balance ?? 0) - ($wallet->reserved ?? 0),
            'reserved_credits' => $wallet->reserved ?? 0,
            'total_generations' => Generation::query()
                ->where('user_id', $user->getKey())
                ->where('status', GenerationStatus::Completed)
                ->count(),
            'credits_used_this_month' => abs($used),
            'month_label' => $month->format('F Y'),
        ];
    }
}
