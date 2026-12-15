<?php

namespace App\Domain\Billing\Actions;

use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\Enums\CreditOutcome;
use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Enums\SettlementResult;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\ReservationService;
use App\Domain\Identity\Enums\UserStatus;
use App\Notifications\PaymentReceipt;
use Illuminate\Support\Facades\DB;
use Stripe\Checkout\Session;

/**
 * Marks a payment Paid and adds its credits; the only path that adds purchased credits (HLD B3.3 C,
 * B3.5). The session must come from Stripe itself: a webhook whose signature was verified, or the
 * Stripe API (payments:reconcile, D-063). Locks user -> wallet -> payment (C3) and settles only a
 * Pending payment, so the webhook and the reconciliation together add the credits at most once.
 */
class SettlePaidPayment
{
    public function __construct(
        private CreditLedger $ledger,
        private ReservationService $reservations,
    ) {}

    public function handle(Payment $payment, Session $session, bool $livemode): SettlementResult
    {
        return DB::transaction(fn (): SettlementResult => $this->settle($payment, $session, $livemode), attempts: 3);
    }

    private function settle(Payment $payment, Session $session, bool $livemode): SettlementResult
    {
        [$user] = $this->reservations->lockWallet($payment->user_id);
        $payment = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

        if (! $this->matches($payment, $session, $livemode)) {
            return SettlementResult::Mismatch;
        }

        if ($payment->status === PaymentStatus::Paid) {
            return SettlementResult::AlreadyPaid;
        }

        if ($payment->status === PaymentStatus::Failed) {
            return SettlementResult::AlreadyFailed;
        }

        $intent = $session->payment_intent;

        $payment->forceFill([
            'status' => PaymentStatus::Paid,
            'paid_at' => now(),
            'stripe_payment_intent_id' => is_string($intent) ? $intent : $intent?->id,
        ]);

        if ($user->status === UserStatus::Deleted) {
            $payment->forceFill(['credit_outcome' => CreditOutcome::NotGrantedAccountDeleted])->save();

            return SettlementResult::AccountDeleted;
        }

        $this->ledger->creditForPurchase($user, $payment);
        $payment->forceFill(['credit_outcome' => CreditOutcome::Granted, 'credited_at' => now()])->save();

        // A receipt that can't be sent must not undo the credits or make Stripe retry.
        DB::afterCommit(fn () => rescue(fn () => $user->notify(new PaymentReceipt($payment))));

        return SettlementResult::Credited;
    }

    /** What Stripe was paid is exactly what the app asked for (HLD B3.3 C). */
    private function matches(Payment $payment, Session $session, bool $livemode): bool
    {
        return $payment->stripe_session_id === $session->id
            && $payment->livemode === $livemode
            && $session->payment_status === Session::PAYMENT_STATUS_PAID
            && $session->amount_total === $payment->amount_cents
            && strtolower((string) $session->currency) === strtolower($payment->currency);
    }
}
