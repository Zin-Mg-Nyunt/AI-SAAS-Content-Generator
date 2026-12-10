<?php

namespace App\Domain\Generation\Enums;

/** Stored generation states (HLD B2.1). Only Queued, Processing and Streaming are active. */
enum GenerationStatus: string
{
    case Queued = 'queued';
    case Processing = 'processing';
    case Streaming = 'streaming';
    case Completed = 'completed';
    case Incomplete = 'incomplete';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function isActive(): bool
    {
        return match ($this) {
            self::Queued, self::Processing, self::Streaming => true,
            default => false,
        };
    }

    public function isFinal(): bool
    {
        return ! $this->isActive();
    }

    /**
     * Statuses that hold `active_user_id` (the unique one-active-generation index).
     *
     * @return list<string>
     */
    public static function activeValues(): array
    {
        return [self::Queued->value, self::Processing->value, self::Streaming->value];
    }
}
