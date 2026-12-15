<?php

namespace App\Domain\Providers\Data;

use App\Domain\Providers\Enums\ErrorClass;
use App\Domain\Providers\Enums\FinishKind;

/**
 * The outcome of one call (HLD C4.2). `errorCode` is a short technical reason for logs and
 * monitoring. `providerMessage` is the provider's own error text: mask it before it is logged or
 * shown, and it is never set for a refused request (400), whose text could echo the prompt. For a daily quota, `retryAfterSeconds`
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
        public ?string $providerMessage = null,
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
        ?string $providerMessage = null,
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
            providerMessage: $class === ErrorClass::InvalidRequest ? null : $providerMessage,
        );
    }

    /** The provider worked as configured: Completed, or cut at the output budget (HLD C4.4). */
    public function providerWorked(): bool
    {
        return $this->finish === FinishKind::Completed || $this->finish === FinishKind::MaxTokens;
    }
}
