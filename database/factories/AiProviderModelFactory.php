<?php

namespace Database\Factories;

use App\Domain\Providers\Models\AiProvider;
use App\Domain\Providers\Models\AiProviderModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiProviderModel>
 */
class AiProviderModelFactory extends Factory
{
    protected $model = AiProviderModel::class;

    /**
     * Fake ids and numbers: tests never use real model ids or real quotas.
     */
    public function definition(): array
    {
        return [
            'provider_id' => AiProvider::factory(),
            'model_id' => 'test-model-'.fake()->unique()->numberBetween(1, 99999),
            'label' => 'Test model',
            'is_enabled' => true,
            'max_concurrency' => 2,
            'first_token_timeout_s' => 15,
            'languages' => ['en', 'my'],
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => ['is_active_for_generation' => true]);
    }

    public function withLimits(int $rpm = 10, int $tpm = 100_000, int $rpd = 100): static
    {
        return $this->state(fn (array $attributes) => ['rpm_limit' => $rpm, 'tpm_limit' => $tpm, 'rpd_limit' => $rpd]);
    }
}
