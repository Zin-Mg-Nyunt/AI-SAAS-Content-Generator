<?php

namespace App\Console\Commands;

use App\Domain\Billing\Actions\SettlePaidPayment;
use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Enums\SettlementResult;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\StripeCheckout;
use App\Domain\Billing\StripeConfig;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Stripe\Checkout\Session;
use Stripe\Exception\ApiErrorException;
use Throwable;

/**
 * Asks Stripe about payments still Pending after their checkout closed (HLD B3.3 D). When Stripe was
 * paid but no webhook arrived, the payment is settled the same way the webhook does it (D-063), and
 * an operator is told to fix the webhook. Every change applies only while the payment is Pending, so
 * a webhook arriving at the same moment never leads to a second grant.
 */
#[Signature('payments:reconcile')]
#[Description('Close abandoned checkouts and credit payments whose webhook never arrived (HLD B3.3)')]
class ReconcilePayments extends Command
{
    public function handle(StripeCheckout $stripe, SettlePaidPayment $settle): int
    {
        if (blank(config('services.stripe.secret'))) {
            $this->components->info('Stripe is not configured; nothing to do.');

            return self::SUCCESS;
        }

        $payments = Payment::query()
            ->where('status', PaymentStatus::Pending)
            ->where('livemode', StripeConfig::livemode())
            ->where('expires_at', '<=', now()->subMinutes((int) config('billing.reconcile_grace_minutes')))
            // Paid, but it doesn't match the purchase: reported once, a person must look into it.
            ->whereNull('stripe_paid_detected_at')
            ->lazyById(100);

        $checked = 0;

        foreach ($payments as $payment) {
            try {
                $this->reconcile($payment, $stripe, $settle);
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
            } catch (Throwable $exception) {
                // Rolled back; the next run tries again. The other payments must not wait for it.
                report($exception);
            }
        }

        $this->components->info("{$checked} payment(s) checked.");

        return self::SUCCESS;
    }

    /**
     * @throws ApiErrorException
     */
    private function reconcile(Payment $payment, StripeCheckout $stripe, SettlePaidPayment $settle): void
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

        $result = $settle->handle($payment, $session, StripeConfig::livemode());

        if ($result === SettlementResult::Mismatch && ! $this->updateUnsettled($payment, ['stripe_paid_detected_at' => now()])) {
            return;
        }

        $message = $result === SettlementResult::Credited
            ? 'Stripe was paid but no webhook arrived: the credits were added by reconciliation, check the webhook'
            : $result->problem();

        if ($message !== null) {
            Log::critical($message, [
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
