<?php

namespace App\Domain\Billing;

use App\Domain\Billing\Enums\ReservationStatus;
use App\Domain\Billing\Exceptions\CreditException;
use App\Domain\Billing\Models\CreditReservation;
use App\Domain\Billing\Models\Wallet;
use App\Domain\Generation\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The only code that changes `wallets.reserved` and `credit_reservations` (HLD B3.1, C3).
 *
 * Every method runs inside the caller's transaction, after the caller has locked, in this order,
 * the user row and the wallet (`lockWallet()`), then the generation row. This service locks the
 * reservation last, so the HLD C3 order user -> wallet -> generation -> reservation holds.
 * Finalise and release are exactly-once: a conditional `UPDATE … WHERE status = 'reserved'` must
 * change one row, otherwise nothing else moves (a duplicate job run, the watchdog or a cancel that
 * lost the race gets `false`).
 */
class ReservationService
{
    public function __construct(private CreditLedger $ledger) {}

    /**
     * Locks the user row, then the wallet (HLD C3).
     *
     * @return array{User, Wallet}
     */
    public function lockWallet(User|int $user): array
    {
        $this->requireTransaction();

        $userId = $user instanceof User ? $user->getKey() : $user;
        $lockedUser = User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();
        $wallet = Wallet::query()->whereKey($userId)->lockForUpdate()->firstOrFail();

        return [$lockedUser, $wallet];
    }

    /**
     * Holds `$amount` credits for a new generation (HLD B3.1 "atomic reserve").
     *
     * @throws CreditException
     */
    public function reserve(Wallet $lockedWallet, Generation $generation, int $amount): CreditReservation
    {
        $this->requireTransaction();

        if ($amount <= 0) {
            throw CreditException::invalidAmount();
        }

        if ($lockedWallet->balance - $lockedWallet->reserved < $amount) {
            throw CreditException::insufficientCredits();
        }

        $reservation = CreditReservation::query()->create([
            'generation_id' => $generation->id,
            'user_id' => $lockedWallet->user_id,
            'amount' => $amount,
            'status' => ReservationStatus::Reserved,
        ]);

        $lockedWallet->increment('reserved', $amount);

        return $reservation;
    }

    /**
     * Charges the held credit: Completed, or a cancel confirmed after output started (HLD B3.1,
     * D-028). Writes the one ledger row for the generation.
     *
     * @throws CreditException
     */
    public function finalise(User $user, Generation $generation, bool $cancelledAfterOutput = false): bool
    {
        $reservation = $this->settle($generation, ReservationStatus::Finalized);

        if ($reservation === null) {
            return false;
        }

        $this->ledger->debitForGeneration($user, $generation->id, $reservation->amount, $cancelledAfterOutput);

        return true;
    }

    /** Gives the held credit back: Incomplete, Failed, Expired, Cancelled before output, deletion. */
    public function release(Generation $generation): bool
    {
        return $this->settle($generation, ReservationStatus::Released) !== null;
    }

    private function settle(Generation $generation, ReservationStatus $to): ?CreditReservation
    {
        $this->requireTransaction();

        $reservation = CreditReservation::query()
            ->where('generation_id', $generation->id)
            ->lockForUpdate()
            ->first();

        if ($reservation === null || $reservation->status !== ReservationStatus::Reserved) {
            return null;
        }

        $changed = CreditReservation::query()
            ->whereKey($reservation->id)
            ->where('status', ReservationStatus::Reserved->value)
            ->update(['status' => $to->value, 'updated_at' => now()]);

        if ($changed !== 1) {
            return null;
        }

        Wallet::query()->whereKey($reservation->user_id)->decrement('reserved', $reservation->amount);

        return $reservation;
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Reservations change only inside the caller\'s locked transaction (HLD C3).');
        }
    }
}
