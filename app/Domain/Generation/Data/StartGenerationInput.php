<?php

namespace App\Domain\Generation\Data;

use App\Domain\Generation\Enums\OutputLength;
use App\Domain\Generation\Enums\ToneType;

/** What the user chose on the Generate form (HLD B2.1 step 1), already validated. */
final readonly class StartGenerationInput
{
    public function __construct(
        public int $templateId,
        public string $prompt,
        public ToneType $toneType,
        public int $toneId,
        public string $language,
        public string $clientRequestId,
        /** The AI model the user chose (D-069). */
        public int $modelId,
        public OutputLength $outputLength,
    ) {}
}
