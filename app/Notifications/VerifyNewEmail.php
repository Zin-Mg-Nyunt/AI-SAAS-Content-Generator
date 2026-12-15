<?php

namespace App\Notifications;

use App\Domain\Identity\Models\EmailChangeRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent to the NEW address; the link confirms the change (HLD B1.3). */
class VerifyNewEmail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private string $token) {}

    /**
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $brand = app(MailBranding::class);

        return (new MailMessage)
            ->subject('Confirm your new email address')
            ->greeting('Confirm your new email')
            ->line("Someone asked to use this address for a {$brand->siteName()} account. Confirm it to finish the change.")
            ->action('Confirm email address', route('email-change.confirm', ['token' => $this->token]))
            ->line('The link works for '.EmailChangeRequest::EXPIRES_MINUTES.' minutes. Until it is used, the account keeps its current email.')
            ->line("If you didn't ask for this, you can ignore this email. Nothing changes.");
    }
}
