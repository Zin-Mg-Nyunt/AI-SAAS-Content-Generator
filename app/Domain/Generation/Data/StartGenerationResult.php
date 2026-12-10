<?php

namespace App\Domain\Generation\Data;

use App\Domain\Generation\Models\Generation;

/** `created` is false when a repeated request with the same client_request_id found its generation. */
final readonly class StartGenerationResult
{
    public function __construct(public Generation $generation, public bool $created) {}
}
