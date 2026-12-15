<?php

namespace App\Mail;

use App\Domain\Admin\Models\ErrorLog;
use App\Notifications\MailBranding;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Critical error alert to an admin (HLD C7.5, G-27). Shows the redacted error record only. */
class CriticalErrorAlert extends Mailable
{
    public function __construct(public ErrorLog $error, public bool $isFollowUp) {}

    public function envelope(): Envelope
    {
        $prefix = $this->isFollowUp ? 'Still happening' : 'Critical error';

        return new Envelope(subject: "[{$prefix}] ".app(MailBranding::class)->siteName().': '.mb_strimwidth($this->error->message, 0, 100, '…'));
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.critical-error-alert',
            with: [
                'salutation' => app(MailBranding::class)->salutation(),
                'cooldown' => (int) config('alerts.cooldown_minutes'),
                'timezone' => (string) config('app.timezone'),
            ],
        );
    }
}
