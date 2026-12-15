<?php

namespace App\Notifications;

use App\Domain\Billing\Models\Payment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent once the credits of a purchase were added (HLD B3.2). Everything in it is the payment's own snapshot. */
class PaymentReceipt extends Notification implements ShouldQueue
{
    use Queueable;

    /** Overrides the worker's --tries (HLD C7.3: retries with backoff). */
    public int $tries = 3;

    public function __construct(private Payment $payment) {}

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    /**
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $payment = $this->payment;

        return (new MailMessage)
            ->subject("Your receipt: {$payment->credits} credits")
            ->markdown('mail.payment-receipt', [
                'credits' => $payment->credits,
                'package' => (string) $payment->package_snapshot['name'],
                'amount' => '$'.number_format($payment->amount_cents / 100, 2).' '.strtoupper($payment->currency),
                'paidAt' => $payment->paid_at?->format('j M Y, H:i').' UTC',
                'paymentNumber' => $payment->id,
                'isTestPayment' => ! $payment->livemode,
                'billingUrl' => route('billing'),
                'salutation' => app(MailBranding::class)->salutation(),
            ]);
    }
}
