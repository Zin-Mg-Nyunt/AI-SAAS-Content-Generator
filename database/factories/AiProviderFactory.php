<?php

namespace Database\Factories;

use App\Domain\Providers\Models\AiProvider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiProvider>
 */
class AiProviderFactory extends Factory
{
    protected $model = AiProvider::class;

    public function definition(): array
    {
        return [
            'driver' => 'gemini',
            'label' => 'Google Gemini',
            'credentials' => ['api_key' => 'test-key-not-real'],
            'is_enabled' => true,
        ];
    }

    public function withoutKey(): static
    {
        return $this->state(fn (array $attributes) => ['credentials' => null]);
    }
}
