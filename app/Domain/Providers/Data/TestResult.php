<?php

namespace App\Domain\Providers\Data;

use App\Domain\Providers\Enums\ErrorClass;

/** Admin Test Connection (HLD C4.4): one tiny real call, kept out of user metrics. */
final readonly class TestResult
{
    public function __construct(
        public bool $ok,
        public int $latencyMs,
        public ?ErrorClass $errorClass = null,
        public ?string $errorCode = null,
        public ?int $httpStatus = null,
    ) {}
}
