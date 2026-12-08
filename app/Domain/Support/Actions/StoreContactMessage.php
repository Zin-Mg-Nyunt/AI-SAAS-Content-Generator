<?php

namespace App\Domain\Support\Actions;

use App\Domain\Support\Enums\ContactMessageStatus;
use App\Domain\Support\Models\ContactMessage;
use Illuminate\Support\Str;

/**
 * Stores one contact form message as New (HLD B5.6). The visitor's IP is kept only as a keyed
 * hash; no user id is stored, so a guest and a signed-in user are handled the same way.
 */
class StoreContactMessage
{
    /** A form submitted faster than this was filled by a script (HLD A4 section 8). */
    public const int MINIMUM_FILL_MILLISECONDS = 3000;

    public function handle(string $name, string $email, string $subject, string $message, string $ip): ContactMessage
    {
        return ContactMessage::create([
            'name' => trim($name),
            'email' => Str::lower(trim($email)),
            'subject' => trim($subject),
            'message' => trim($message),
            'status' => ContactMessageStatus::New,
            'ip_hash' => hash_hmac('sha256', $ip, (string) config('app.key')),
        ]);
    }

    /**
     * True when the honeypot field is filled or the form was sent too fast. The caller answers
     * these as a success without storing anything, so a bot learns nothing.
     */
    public function isAutomated(?string $honeypot, mixed $startedAtMilliseconds, ?int $nowMilliseconds = null): bool
    {
        if (filled($honeypot)) {
            return true;
        }

        if (! is_numeric($startedAtMilliseconds)) {
            return true;
        }

        $now = $nowMilliseconds ?? (int) floor(microtime(true) * 1000);

        return $now - (int) $startedAtMilliseconds < self::MINIMUM_FILL_MILLISECONDS;
    }
}
