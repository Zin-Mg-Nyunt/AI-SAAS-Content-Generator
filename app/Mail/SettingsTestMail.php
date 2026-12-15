<?php

namespace App\Mail;

use App\Notifications\MailBranding;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Settings → Email → Send test email (HLD D-037): proves the mail server and the saved sender work. */
class SettingsTestMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Test email from '.app(MailBranding::class)->siteName());
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.settings-test',
            with: ['salutation' => app(MailBranding::class)->salutation()],
        );
    }
}
