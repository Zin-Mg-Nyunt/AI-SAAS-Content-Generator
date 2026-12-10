<?php

namespace App\Domain\Generation\Data;

use App\Domain\Generation\Enums\GenerationStatus;

/**
 * Result of a cancel request (HLD B2.1 step 10, A3): `cancelled` with the credit outcome,
 * `output_started` (409, confirmation needed) or `already_ended` (409, with the final status).
 */
final readonly class CancelOutcome
{
    private function __construct(
        public string $kind,
        public ?string $credit = null,
        public ?GenerationStatus $status = null,
    ) {}

    public static function cancelled(string $credit): self
    {
        return new self('cancelled', credit: $credit);
    }

    public static function outputStarted(): self
    {
        return new self('output_started');
    }

    public static function alreadyEnded(GenerationStatus $status): self
    {
        return new self('already_ended', status: $status);
    }
}
