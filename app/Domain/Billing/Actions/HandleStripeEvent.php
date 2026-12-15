<?php

namespace App\Domain\Billing\Actions;

use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\Enums\CreditOutcome;
use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\StripeWebhookEvent;
use App\Domain\Billing\ReservationService;
use App\Domain\Billing\StripeConfig;
use App\Domain\Identity\Enums\UserStatus;
use App\Notifications\PaymentReceipt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Stripe\Checkout\Session;
use Stripe\Event;

/**
 * Applies one Stripe event whose signature has been verified (HLD B3.2, B3.3 B-C, B3.5); the only
 * path that adds purchased credits. One transaction records the event id, then locks
 * user -> wallet -> payment (C3) and settles the payment. A repeated event does nothing, and a
 * payment is settled only while Pending, so its credits are added at most once. Any exception rolls
 * everything back, so Stripe's next delivery is processed from the start.
 */
class HandleStripeEvent
{
    private const array TYPES = [
        Event::CHECKOUT_SESSION_COMPLETED,
        Event::CHECKOUT_SESSION_ASYNC_PAYMENT_SUCCEEDED,
        Event::CHECKOUT_SESSION_ASYNC_PAYMENT_FAILED,
        Event::CHECKOUT_SESSION_EXPIRED,
    ];

    public function __construct(
        private CreditLedger $ledger,
        private ReservationService $reservations,
    ) {}

    public function handle(Event $event): void
    {
        if ($event->livemode !== StripeConfig::livemode()) {
            Log::warning('Stripe event of the other mode ignored', ['event_id' => $event->id, 'livemode' => $event->livemode]);

            return;
        }

        $session = $event->data->object ?? null;

        if (! in_array($event->type, self::TYPES, true) || ! $session instanceof Session) {
            return;
        }

        // Retried on a deadlock. Logged only once it is committed.
        $problem = DB::transaction(fn (): ?string => $this->apply($event, $session), attempts: 3);

        if ($problem !== null) {
            Log::critical($problem, [
                'event_id' => $event->id,
                'payment_id' => $session->metadata->payment_id ?? null,
                'stripe_session_id' => $session->id,
            ]);
        }
    }

    /** Returns what an operator must look into, if anything. */
    private function apply(Event $event, Session $session): ?string
    {
        // A simultaneous delivery of the same event waits here for the first one to commit.
        $isNew = StripeWebhookEvent::query()->insertOrIgnore([
            'stripe_event_id' => $event->id,
            'type' => $event->type,
            'livemode' => $event->livemode,
            'processed_at' => now(),
        ]) === 1;

        if (! $isNew) {
            return null;
        }

        $isPaid = match ($event->type) {
            Event::CHECKOUT_SESSION_COMPLETED,
            Event::CHECKOUT_SESSION_ASYNC_PAYMENT_SUCCEEDED => $session->payment_status !== Session::PAYMENT_STATUS_UNPAID,
            default => false,
        };

        // Checkout finished with a delayed payment method: its own event follows.
        if (! $isPaid && $event->type === Event::CHECKOUT_SESSION_COMPLETED) {
            return null;
        }

        $paymentId = (string) ($session->metadata->payment_id ?? '');

        // Not a purchase of this app.
        if ($paymentId === '') {
            return null;
        }

        $userId = ctype_digit($paymentId) ? Payment::query()->whereKey($paymentId)->value('user_id') : null;

        if ($userId === null) {
            return $isPaid ? 'Stripe payment for an unknown purchase' : null;
        }

        [$user] = $this->reservations->lockWallet((int) $userId);
        $payment = Payment::query()->whereKey($paymentId)->lockForUpdate()->firstOrFail();

        if (! $isPaid) {
            if ($payment->status === PaymentStatus::Pending && $payment->stripe_session_id === $session->id) {
                $payment->forceFill(['status' => PaymentStatus::Failed])->save();
            }

            return null;
        }

        if (! $this->matches($payment, $session, $event->livemode)) {
            return 'Stripe payment does not match the purchase';
        }

        if ($payment->status === PaymentStatus::Paid) {
            return null;
        }

        if ($payment->status === PaymentStatus::Failed) {
            return 'Stripe payment received for a failed purchase';
        }

        $intent = $session->payment_intent;

        $payment->forceFill([
            'status' => PaymentStatus::Paid,
            'paid_at' => now(),
            'stripe_payment_intent_id' => is_string($intent) ? $intent : $intent?->id,
        ]);

        if ($user->status === UserStatus::Deleted) {
            $payment->forceFill(['credit_outcome' => CreditOutcome::NotGrantedAccountDeleted])->save();

            return 'Payment received for a deleted account';
        }

        $this->ledger->creditForPurchase($user, $payment);
        $payment->forceFill(['credit_outcome' => CreditOutcome::Granted, 'credited_at' => now()])->save();

        // A receipt that can't be sent must not undo the credits or make Stripe retry.
        DB::afterCommit(fn () => rescue(fn () => $user->notify(new PaymentReceipt($payment))));

        return null;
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
