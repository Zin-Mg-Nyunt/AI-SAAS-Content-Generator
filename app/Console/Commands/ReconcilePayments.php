<?php

namespace App\Console\Commands;

use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\StripeCheckout;
use App\Domain\Billing\StripeConfig;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Stripe\Checkout\Session;
use Stripe\Exception\ApiErrorException;

/**
 * Asks Stripe about payments still Pending after their checkout closed (HLD B3.3 D). It never adds
 * credits or marks a payment Paid: when Stripe was paid but no webhook arrived, an operator is told
 * to resend the event. Each change is one conditional update, so a webhook arriving at the same
 * moment always wins.
 */
#[Signature('payments:reconcile')]
#[Description('Close abandoned checkouts and report payments whose webhook never arrived (HLD B3.3)')]
class ReconcilePayments extends Command
{
    public function handle(StripeCheckout $stripe): int
    {
        if (blank(config('services.stripe.secret'))) {
            $this->components->info('Stripe is not configured; nothing to do.');

            return self::SUCCESS;
        }

        $payments = Payment::query()
            ->where('status', PaymentStatus::Pending)
            ->where('livemode', StripeConfig::livemode())
            ->where('expires_at', '<=', now()->subMinutes((int) config('billing.reconcile_grace_minutes')))
            // Already reported; only the webhook can settle it now.
            ->whereNull('stripe_paid_detected_at')
            ->lazyById(100);

        $checked = 0;

        foreach ($payments as $payment) {
            try {
                $this->reconcile($payment, $stripe);
                $checked++;
            } catch (ApiErrorException $exception) {
                // Stripe's own message is left out: it can quote part of a key.
                Log::error('Payment reconciliation request failed', [
                    'payment_id' => $payment->id,
                    'exception' => $exception::class,
                    'http_status' => $exception->getHttpStatus(),
                    'stripe_code' => $exception->getStripeCode(),
                    'stripe_request_id' => $exception->getRequestId(),
                ]);

                // 400 and 404 are about this one session; anything else would fail for the rest too.
                if (! in_array($exception->getHttpStatus(), [400, 404], true)) {
                    $this->components->error('Stripe is not available; the rest is left for the next run.');

                    return self::FAILURE;
                }
            }
        }

        $this->components->info("{$checked} payment(s) checked.");

        return self::SUCCESS;
    }

    /**
     * @throws ApiErrorException
     */
    private function reconcile(Payment $payment, StripeCheckout $stripe): void
    {
        // Stripe never answered when the checkout was opened, so the user got no payment page.
        if ($payment->stripe_session_id === null) {
            $this->updateUnsettled($payment, ['status' => PaymentStatus::Failed]);

            return;
        }

        $session = $stripe->find($payment->stripe_session_id);

        if ($session->status === Session::STATUS_EXPIRED) {
            $this->updateUnsettled($payment, ['status' => PaymentStatus::Failed]);

            return;
        }

        if ($session->status === Session::STATUS_OPEN) {
            // The webhook, or the next run, sees the result.
            $stripe->expire($payment->stripe_session_id);

            return;
        }

        // Finished with a delayed payment method that has not settled yet.
        if ($session->payment_status === Session::PAYMENT_STATUS_UNPAID) {
            return;
        }

        if ($this->updateUnsettled($payment, ['stripe_paid_detected_at' => now()])) {
            Log::critical('Stripe was paid but no webhook arrived: fix the webhook and resend the event from the Stripe Dashboard', [
                'payment_id' => $payment->id,
                'stripe_session_id' => $payment->stripe_session_id,
            ]);
        }
    }

    /**
     * Only if nothing has changed since it was read.
     *
     * @param  array<string, mixed>  $values
     */
    private function updateUnsettled(Payment $payment, array $values): bool
    {
        return Payment::query()
            ->whereKey($payment->id)
            ->where('status', PaymentStatus::Pending)
            ->where('stripe_session_id', $payment->stripe_session_id)
            ->whereNull('stripe_paid_detected_at')
            ->update($values) === 1;
    }
}
