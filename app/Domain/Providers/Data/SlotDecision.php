<?php

namespace App\Domain\Providers\Data;

use Carbon\CarbonInterface;

/**
 * Whether a call may start now (HLD C4.5, C5). When refused, `reason` says why and `retryAfterSeconds`
 * how long to wait (null: re-check soon). `permanent` refusals never clear by waiting.
 */
final readonly class SlotDecision
{
    public function __construct(
        public bool $granted,
        public ?int $leaseId = null,
        public ?string $reason = null,
        public ?int $retryAfterSeconds = null,
        public bool $permanent = false,
        public bool $recovery = false,
        public ?CarbonInterface $minuteWindowStart = null,
        public ?CarbonInterface $dayWindowStart = null,
        public int $estimatedTokens = 0,
    ) {}

    public static function wait(string $reason, ?int $retryAfterSeconds = null): self
    {
        return new self(granted: false, reason: $reason, retryAfterSeconds: $retryAfterSeconds);
    }

    public static function refuse(string $reason): self
    {
        return new self(granted: false, reason: $reason, permanent: true);
    }
}
