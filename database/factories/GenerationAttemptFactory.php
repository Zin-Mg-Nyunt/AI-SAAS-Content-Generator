<?php

namespace Database\Factories;

use App\Domain\Generation\Enums\AttemptOutcome;
use App\Domain\Generation\Enums\AttemptPurpose;
use App\Domain\Generation\Models\GenerationAttempt;
use App\Domain\Providers\Models\AiProviderModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A completed test attempt by default (no generation).
 *
 * @extends Factory<GenerationAttempt>
 */
class GenerationAttemptFactory extends Factory
{
    protected $model = GenerationAttempt::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'generation_id' => null,
            'provider_model_id' => AiProviderModel::factory(),
            'attempt_no' => 1,
            'purpose' => AttemptPurpose::Test,
            'started_at' => now(),
            'first_token_ms' => 400,
            'total_ms' => 1200,
            'outcome' => AttemptOutcome::Completed,
            'finish_reason' => 'STOP',
        ];
    }
}
