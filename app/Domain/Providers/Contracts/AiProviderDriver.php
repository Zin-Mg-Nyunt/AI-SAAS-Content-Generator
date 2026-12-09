<?php

namespace App\Domain\Providers\Contracts;

use App\Domain\Providers\Data\GenerationPrompt;
use App\Domain\Providers\Data\ProviderModelConfig;
use App\Domain\Providers\Data\ProviderResult;
use App\Domain\Providers\Data\TestResult;
use App\Domain\Providers\Enums\ErrorClass;
use Illuminate\Http\Client\Response;
use Throwable;

/**
 * One provider behind a common interface (HLD C4.2): the scheduler, outcome checks and monitoring
 * never see provider formats. A driver makes exactly one HTTP call per `stream()` and never retries
 * (HLD G-30); failures come back in the result, not as exceptions.
 */
interface AiProviderDriver
{
    public function stream(GenerationPrompt $prompt, ProviderModelConfig $model, StreamSink $sink): ProviderResult;

    public function testConnection(ProviderModelConfig $model): TestResult;

    public function classifyError(Throwable|Response $error): ErrorClass;
}
