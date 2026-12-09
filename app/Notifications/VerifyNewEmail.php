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
        return (new MailMessage)
            ->subject('Confirm your new email address')
            ->line('Confirm this address to use it for your account. The link works for '.EmailChangeRequest::EXPIRES_MINUTES.' minutes.')
            ->action('Confirm email address', route('email-change.confirm', ['token' => $this->token]))
            ->line('If you did not ask for this, ignore this email. Nothing changes until the link is used.');
    }
}
