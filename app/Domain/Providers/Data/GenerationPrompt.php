<?php

namespace App\Domain\Providers\Data;

/** What one call sends (HLD C4.2). The language instruction is already part of `systemText` (C5.3). */
final readonly class GenerationPrompt
{
    public function __construct(
        public string $systemText,
        public string $userText,
        public string $language,
        public ?float $temperature = null,
    ) {}
}
