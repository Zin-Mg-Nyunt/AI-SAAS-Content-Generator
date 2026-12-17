<?php

namespace App\Domain\Generation;

use App\Domain\Generation\Enums\StreamEventType;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Models\GenerationStreamChunk;

/**
 * Stored stream events (HLD C6). A `chunk` stores its text as the payload; every other type stores
 * JSON. Every writer holds the generation row lock, so `seq` is strictly increasing without gaps.
 */
class GenerationEvents
{
    /**
     * What the user reads for each failure code (D-072): the real reason, then what to do. The
     * wording never blames "a technical problem"; most failures are the AI service's.
     */
    private const array FAILURES = [
        'provider_busy' => ['This AI model is very busy: too many people are using it right now.', 'Choose another model, or try again in a few minutes.'],
        'rate_limited' => ['This AI model has reached its limit of requests for the moment.', 'Choose another model, or try again in a minute.'],
        'daily_quota' => ['This AI model has reached its limit for today.', 'Choose another model, or try again tomorrow.'],
        'timeout' => ['The AI model took too long to answer, so we stopped waiting.', 'Choose another model, or try again in a few minutes.'],
        'unreachable' => ["We couldn't connect to the AI service.", 'Please try again in a moment.'],
        'provider_error' => ["The AI service had a problem on its side and couldn't answer.", 'Choose another model, or try again in a few minutes.'],
        'model_unavailable' => ["This AI model isn't available right now.", 'Choose another model.'],
        'request_rejected' => ["The AI service didn't accept this request.", 'Choose another model, or change your topic.'],
        'too_large' => ['This request is too large for this AI model.', 'Shorten your topic, or choose another model.'],
        'interrupted' => ['The AI service stopped before the text was finished.', 'Please try again.'],
        'malformed' => ["The AI model sent an answer we couldn't use.", 'Please try again, or choose another model.'],
        'empty_output' => ['The AI model returned no text.', 'Please try again, or choose another model.'],
        'blocked' => ["This request couldn't be completed.", ''],
        // Our own worker stopped (restart or crash) before any text arrived.
        'stopped' => ['The generation stopped before it could finish.', 'Please try again.'],
    ];

    /**
     * Appends one event; the caller holds the generation row lock.
     *
     * The last `seq` is read with a locking read: a plain read inside a MySQL REPEATABLE READ
     * transaction sees the snapshot taken at the transaction's first read, which can predate a
     * chunk the worker committed while this transaction waited for the generation lock.
     *
     * @param  string|array<string, mixed>  $payload
     */
    public function append(Generation $lockedGeneration, StreamEventType $type, string|array $payload, int $attemptNo = 1): int
    {
        $seq = (int) GenerationStreamChunk::query()->where('generation_id', $lockedGeneration->id)->lockForUpdate()->max('seq') + 1;

        GenerationStreamChunk::query()->create([
            'generation_id' => $lockedGeneration->id,
            'seq' => $seq,
            'attempt_no' => $attemptNo,
            'type' => $type,
            'payload' => is_array($payload) ? json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : $payload,
        ]);

        return $seq;
    }

    public static function failureMessage(string $code): string
    {
        [$reason, $advice] = self::FAILURES[$code] ?? self::FAILURES['stopped'];

        return trim("{$reason} No credit was used. {$advice}");
    }

    /**
     * @param  string|null  $providerMessage  the AI service's own words, already masked and safe for the user
     * @return array{code: string, message: string}
     */
    public static function errorPayload(string $code, ?string $providerMessage = null): array
    {
        $message = self::failureMessage($code);

        return ['code' => $code, 'message' => $providerMessage === null ? $message : "{$message} The AI service said: “{$providerMessage}”"];
    }
}
