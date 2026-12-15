<?php

namespace App\Domain\Billing;

use App\Domain\Billing\Enums\CreditTransactionType;
use App\Domain\Billing\Exceptions\CreditException;
use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\Wallet;
use App\Domain\Identity\Enums\UserStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The only code that changes `wallets.balance` (HLD C3). Every method is one transaction
 * that locks the user row and then the wallet (lock order C3), writes one insert-only
 * ledger row with the balance before and after, and updates the balance. Called inside an
 * outer transaction (e.g. email verification) it joins it, so all of it commits or rolls
 * back together. `wallets.reserved` belongs to ReservationService (phase 7).
 */
class CreditLedger
{
    /**
     * Signup bonus (HLD B1.1). One per user: the ledger's unique key refuses a second one.
     *
     * @throws CreditException
     */
    public function grant(User $user, int $amount): CreditTransaction
    {
        if ($amount <= 0) {
            throw CreditException::invalidAmount();
        }

        return $this->change($user, $amount, CreditTransactionType::SignupBonus, 'user', (string) $user->getKey(), gains: true);
    }

    /**
     * Admin adjustment (HLD B5.3): a reason is required, and a deduction may not exceed the
     * available credits. The caller writes the admin activity log entry in the same transaction.
     *
     * @throws CreditException
     */
    public function adjust(User $user, int $amount, User $admin, string $reason): CreditTransaction
    {
        $reason = trim($reason);

        if ($amount === 0) {
            throw CreditException::invalidAmount();
        }

        if ($reason === '') {
            throw CreditException::reasonRequired();
        }

        return $this->change(
            $user, $amount, CreditTransactionType::AdminAdjustment, null, null,
            gains: $amount > 0, adminId: (int) $admin->getKey(), reason: $reason,
        );
    }

    /**
     * Charge for a Completed generation, or for a cancel confirmed after output started
     * (HLD B3.1, D-028). One debit per generation: the ledger's unique key refuses a second.
     * The caller (ReservationService::finalise, phase 7) lowers `reserved` in the same
     * transaction, so the credit was already held and is not checked against `available`.
     *
     * @throws CreditException
     */
    public function debitForGeneration(User $user, string $generationId, int $cost, bool $cancelledAfterOutput = false): CreditTransaction
    {
        if ($cost <= 0) {
            throw CreditException::invalidAmount();
        }

        $type = $cancelledAfterOutput ? CreditTransactionType::GenerationCancelled : CreditTransactionType::Generation;

        return $this->change($user, -$cost, $type, 'generation', $generationId, gains: false, checkAvailable: false);
    }

    /**
     * Adds a purchase's credits (HLD B3.3 C). Called only by the verified webhook, which has
     * locked the payment and found it unsettled. The ledger's unique key refuses a second
     * credit for the same payment.
     *
     * @throws CreditException
     */
    public function creditForPurchase(User $user, Payment $payment): CreditTransaction
    {
        if ($payment->credits <= 0) {
            throw CreditException::invalidAmount();
        }

        return $this->change($user, $payment->credits, CreditTransactionType::Purchase, 'payment', (string) $payment->id, gains: true);
    }

    /**
     * Forfeits the whole remaining balance inside the account deletion transaction (HLD B1.4,
     * C3, F-Q3), after every reservation was released. Writes nothing when the balance is 0.
     *
     * @throws CreditException
     */
    public function forfeitOnDeletion(User $user): ?CreditTransaction
    {
        return DB::transaction(function () use ($user): ?CreditTransaction {
            [, $wallet] = $this->lock($user);

            if ($wallet->reserved !== 0) {
                throw CreditException::reservationsOpen();
            }

            if ($wallet->balance === 0) {
                return null;
            }

            return $this->change(
                $user, -$wallet->balance, CreditTransactionType::AccountDeletionForfeit,
                'user', (string) $user->getKey(), gains: false,
            );
        });
    }

    /**
     * @throws CreditException
     */
    private function change(
        User $user,
        int $amount,
        CreditTransactionType $type,
        ?string $referenceType,
        ?string $referenceId,
        bool $gains,
        bool $checkAvailable = true,
        ?int $adminId = null,
        ?string $reason = null,
    ): CreditTransaction {
        return DB::transaction(function () use ($user, $amount, $type, $referenceType, $referenceId, $gains, $checkAvailable, $adminId, $reason): CreditTransaction {
            [$lockedUser, $wallet] = $this->lock($user);

            if ($gains && $lockedUser->status === UserStatus::Deleted) {
                throw CreditException::accountDeleted();
            }

            $before = $wallet->balance;
            $after = $before + $amount;
            $floor = $checkAvailable ? $wallet->reserved : 0;

            if ($amount < 0 && $after < $floor) {
                throw CreditException::insufficientCredits();
            }

            $transaction = $lockedUser->creditTransactions()->create([
                'type' => $type,
                'amount' => $amount,
                'balance_before' => $before,
                'balance_after' => $after,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'admin_id' => $adminId,
                'reason' => $reason,
            ]);

            $wallet->forceFill(['balance' => $after])->save();
            $user->setRelation('wallet', $wallet);

            return $transaction;
        });
    }

    /**
     * Locks the user row, then the wallet (HLD C3 lock order).
     *
     * @return array{User, Wallet}
     */
    private function lock(User $user): array
    {
        $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
        $wallet = Wallet::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

        return [$lockedUser, $wallet];
    }
}
