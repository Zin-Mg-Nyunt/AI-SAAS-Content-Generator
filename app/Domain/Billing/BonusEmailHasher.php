<?php

namespace App\Domain\Billing;

use Illuminate\Support\Str;
use RuntimeException;

/**
 * HMAC-SHA256 of the normalised email (trimmed, lower-case) with EMAIL_HASH_KEY (HLD B1.4,
 * F-Q1). A plain hash of an email is easy to reverse by guessing; the separate key prevents it.
 */
class BonusEmailHasher
{
    public function hash(string $email): string
    {
        $key = (string) config('app.email_hash_key');

        if ($key === '') {
            throw new RuntimeException('EMAIL_HASH_KEY is not set.');
        }

        return hash_hmac('sha256', Str::lower(trim($email)), $key);
    }
}
