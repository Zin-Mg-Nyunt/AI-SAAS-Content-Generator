<?php

namespace App\Domain\Providers\Data;

use App\Domain\Providers\Enums\ErrorClass;
use App\Domain\Providers\Enums\FinishKind;

/**
 * The outcome of one call (HLD C4.2). `errorCode` is a short technical reason for logs and
 * monitoring (never provider text that could echo the prompt). For a daily quota, `retryAfterSeconds`
 * runs to the quota reset.
 */
final readonly class ProviderResult
{
    public function __construct(
        public string $text,
        public FinishKind $finish,
        public ?string $rawFinishReason,
        public ?int $inputTokens,
        public ?int $outputTokens,
        public ?int $firstTokenMs,
        public int $totalMs,
        public ?ErrorClass $errorClass = null,
        public ?int $httpStatus = null,
        public ?int $retryAfterSeconds = null,
        public bool $dailyQuota = false,
        public ?string $errorCode = null,
    ) {}

    public static function failed(
        ErrorClass $class,
        string $errorCode,
        int $totalMs,
        string $text = '',
        ?int $firstTokenMs = null,
        ?int $httpStatus = null,
        ?int $retryAfterSeconds = null,
        bool $dailyQuota = false,
    ): self {
        return new self(
            text: $text,
            finish: $class === ErrorClass::Blocked ? FinishKind::Blocked : FinishKind::Error,
            rawFinishReason: null,
            inputTokens: null,
            outputTokens: null,
            firstTokenMs: $firstTokenMs,
            totalMs: $totalMs,
            errorClass: $class,
            httpStatus: $httpStatus,
            retryAfterSeconds: $retryAfterSeconds,
            dailyQuota: $dailyQuota,
            errorCode: $errorCode,
        );
    }

    /** The provider worked as configured: Completed, or cut at the output budget (HLD C4.4). */
    public function providerWorked(): bool
    {
        return $this->finish === FinishKind::Completed || $this->finish === FinishKind::MaxTokens;
    }
}
