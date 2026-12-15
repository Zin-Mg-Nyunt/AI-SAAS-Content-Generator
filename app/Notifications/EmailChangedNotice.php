<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent to the OLD address after a change, so an unexpected change is noticed (HLD B1.3). */
class EmailChangedNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private string $newEmail) {}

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
            ->subject('Your account email was changed')
            ->greeting('Your email was changed')
            ->line("The email address of your {$brand->siteName()} account was changed to ".self::mask($this->newEmail).'.')
            ->line('This address no longer signs in to the account.')
            ->line("**Didn't do this?** Reset your password right away and contact support.");
    }

    /** Keeps the first letter of the name and the whole domain: "j***@example.com". */
    public static function mask(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, 1).'***@'.$domain;
    }
}
