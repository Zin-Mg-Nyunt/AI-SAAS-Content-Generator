<?php

namespace App\Domain\Support;

use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\Client\HttpClientException;
use PDOException;
use Stripe\Exception\ExceptionInterface as StripeException;
use Symfony\Component\Mailer\Exception\ExceptionInterface as MailException;
use Throwable;

/**
 * What an error record may contain (HLD C7.5, G-9): never a prompt, generated text, password, key
 * or token. Messages are masked to their pattern, which also groups repeats; context keeps only
 * listed keys with short plain values.
 */
class ErrorSanitizer
{
    private const int MESSAGE_MAX = 300;

    /** Context keys shown to admins; every other key is dropped. */
    private const array CONTEXT_KEYS = [
        'payment_id', 'generation_id', 'user_id', 'event_id', 'stripe_session_id', 'session_id',
        'stripe_code', 'stripe_request_id', 'provider_id', 'provider_model_id', 'http_status',
        'error_class', 'error_code', 'reason', 'exception', 'livemode', 'failures',
        'wallets', 'reserved', 'ledger_users_without_wallet',
    ];

    /** An exception's message, or a fixed one when its own text can quote user data or a key. */
    public function exceptionMessage(Throwable $exception): string
    {
        $name = class_basename($exception);

        return match (true) {
            // Quotes the SQL with its values.
            $exception instanceof PDOException => "{$name}: database error ".$this->mask((string) $exception->getCode(), keepNumbers: true),
            $exception instanceof MailException => 'Email could not be sent: the mail server refused it or did not answer',
            // Quote request or response bodies; Stripe's can quote part of a key.
            $exception instanceof HttpClientException, $exception instanceof GuzzleException, $exception instanceof StripeException => "{$name}: a request to another service failed",
            default => mb_substr(rtrim("{$name}: ".$this->mask($exception->getMessage()), ': '), 0, self::MESSAGE_MAX),
        };
    }

    /** First line only, with quoted text, addresses, ids and numbers replaced. */
    public function mask(string $text, bool $keepNumbers = false): string
    {
        $patterns = [
            '/"[^"]*("|$)/u' => '[…]',
            '/`[^`]*(`|$)/u' => '[…]',
            "/(?<!\w)'.*?('(?!\w)|$)/u" => '[…]',
            '~\b[a-z][a-z0-9+.-]*://\S+~iu' => '[url]',
            '/[^\s@]+@[^\s@]+/u' => '[email]',
            // Ulids, uuids, hashes, keys and tokens: long and with a digit in them.
            '/(?<![\w-])(?=[\w-]*\d)[\w-]{16,}/u' => '[id]',
        ];

        if (! $keepNumbers) {
            $patterns['/\d+/u'] = 'N';
        }

        $line = trim(strtok(mb_scrub($text), "\r\n") ?: '');

        return mb_substr(preg_replace(array_keys($patterns), array_values($patterns), $line) ?? '[unreadable message]', 0, self::MESSAGE_MAX);
    }

    /**
     * @param  array<array-key, mixed>  $context
     * @return array<string, string|int|null>
     */
    public function context(array $context): array
    {
        // Laravel's exception handler calls it userId.
        $context['user_id'] ??= $context['userId'] ?? null;
        $kept = [];

        foreach (self::CONTEXT_KEYS as $key) {
            $value = $context[$key] ?? null;

            $kept[$key] = match (true) {
                $value instanceof Throwable => $value::class,
                is_bool($value) => $value ? 'yes' : 'no',
                is_int($value) => $value,
                is_array($value) => $value === [] ? null : count($value).' row(s)',
                // One plain word or code; anything that looks like a sentence is dropped.
                is_string($value) && preg_match('/^[\w.:\\\\-]{1,150}$/', $value) === 1 => $value,
                default => null,
            };
        }

        return array_filter($kept, fn (string|int|null $value): bool => $value !== null);
    }
}
