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
    /** User-facing failure texts (HLD A6 U2 message table). */
    public const string FAILED_MESSAGE = 'Generation failed because of a technical problem. No credit was used. Please try again.';

    public const string BLOCKED_MESSAGE = "This request couldn't be completed. No credit was used.";

    /**
     * Appends one event; the caller holds the generation row lock.
     *
     * @param  string|array<string, mixed>  $payload
     */
    public function append(Generation $lockedGeneration, StreamEventType $type, string|array $payload, int $attemptNo = 1): int
    {
        $seq = (int) GenerationStreamChunk::query()->where('generation_id', $lockedGeneration->id)->max('seq') + 1;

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
        return $code === 'blocked' ? self::BLOCKED_MESSAGE : self::FAILED_MESSAGE;
    }

    /**
     * @return array{code: string, message: string}
     */
    public static function errorPayload(string $code): array
    {
        return ['code' => $code, 'message' => self::failureMessage($code)];
    }
}
