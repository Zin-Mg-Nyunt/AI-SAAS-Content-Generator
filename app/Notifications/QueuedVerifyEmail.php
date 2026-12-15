<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/** The verification email, sent through the queue; the signed link lasts auth.verification.expire minutes (60). */
class QueuedVerifyEmail extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    /**
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    /**
     * @param  string  $url
     */
    protected function buildMailMessage($url): MailMessage
    {
        $brand = app(MailBranding::class);
        $minutes = (int) config('auth.verification.expire', 60);

        return (new MailMessage)
            ->subject('Verify your email address')
            ->greeting('Confirm your email')
            ->line("Thanks for joining {$brand->siteName()}. Confirm this is your email address to start generating content and buying credits.")
            ->action('Verify email address', $url)
            ->line("The link works for {$minutes} minutes. If it has expired, log in and ask for a new one.")
            ->line("If you didn't create an account, you can ignore this email.");
    }
}
