<?php

namespace App\Domain\Admin;

use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Address;

/**
 * Puts the sender from Settings → Email on every outgoing email (HLD D-037). Without one the
 * sender from MAIL_FROM_* stays. Runs when the email is sent, so queued emails follow a change too.
 */
class ApplyConfiguredMailSender
{
    public function __construct(private SettingsRepository $settings) {}

    public function handle(MessageSending $event): void
    {
        $sender = $this->settings->group('email');

        if (blank($sender['from_address'])) {
            return;
        }

        $event->message->from(new Address((string) $sender['from_address'], (string) $sender['from_name']));
    }
}
