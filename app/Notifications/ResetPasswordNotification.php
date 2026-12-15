<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The password reset email (HLD A3 P2a–P2b, A5). The link opens `/auth?mode=reset…` (set in
 * FortifyServiceProvider) and works once, for auth.passwords.users.expire minutes (60). Also how
 * a Google-only user sets a first password.
 */
class ResetPasswordNotification extends ResetPassword
{
    /**
     * @param  string  $url
     */
    protected function buildMailMessage($url): MailMessage
    {
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new MailMessage)
            ->subject('Reset your password')
            ->greeting('Reset your password')
            ->line('We received a request to reset the password of your account. Choose a new one with the button below. If you signed up with Google, this sets your first password.')
            ->action('Choose a new password', $url)
            ->line("The link works once and expires in {$minutes} minutes. Saving a new password signs you out on your other devices.")
            ->line("If you didn't ask for this, you can ignore this email. Your password stays the same.");
    }
}
