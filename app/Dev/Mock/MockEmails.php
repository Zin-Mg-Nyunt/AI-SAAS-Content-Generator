<?php

namespace App\Dev\Mock;

use App\Domain\Billing\Models\Payment;
use App\Models\User;
use App\Notifications\EmailChangedNotice;
use App\Notifications\PaymentReceipt;
use App\Notifications\QueuedVerifyEmail;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyNewEmail;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;

/**
 * Every email the app sends, rendered with mock data for the preview (/dev/ui/emails). Nothing is
 * saved or sent. Preview-only.
 */
final class MockEmails
{
    /** slug => label */
    public const array EMAILS = [
        'verify-email' => 'Verify your email (account)',
        'reset-password' => 'Reset your password (account)',
        'confirm-new-email' => 'Confirm your new email (account)',
        'email-changed' => 'Your email was changed (account)',
        'payment-receipt' => 'Payment receipt (billing)',
        'payment-receipt-live' => 'Payment receipt, live payment (billing)',
    ];

    public static function render(string $email): ?string
    {
        $message = self::message($email);

        return $message instanceof MailMessage ? (string) $message->render() : null;
    }

    /** Laravel types toMail() as a MailMessage or a Mailable; these notifications build MailMessages. */
    private static function message(string $email): MailMessage|Mailable|null
    {
        $user = self::user();

        return match ($email) {
            'verify-email' => (new QueuedVerifyEmail)->toMail($user),
            'reset-password' => (new ResetPasswordNotification('preview-token'))->toMail($user),
            'confirm-new-email' => (new VerifyNewEmail('preview-token'))->toMail($user),
            'email-changed' => (new EmailChangedNotice('thiri.new@example.com'))->toMail($user),
            'payment-receipt' => (new PaymentReceipt(self::payment(livemode: false)))->toMail($user),
            'payment-receipt-live' => (new PaymentReceipt(self::payment(livemode: true)))->toMail($user),
            default => null,
        };
    }

    private static function user(): User
    {
        $user = new User(['name' => 'Thiri Aung', 'email' => 'thiri.aung@example.com']);
        $user->id = 1;

        return $user;
    }

    private static function payment(bool $livemode): Payment
    {
        $payment = new Payment;
        $payment->forceFill([
            'credits' => 150,
            'amount_cents' => 1299,
            'currency' => 'usd',
            'package_snapshot' => ['name' => 'Creator'],
            'livemode' => $livemode,
            'paid_at' => Carbon::parse('2026-12-14 09:30:00'),
        ]);
        $payment->id = 1024;

        return $payment;
    }
}
