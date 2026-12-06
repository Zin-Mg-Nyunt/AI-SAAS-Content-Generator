<?php

namespace Database\Factories;

use App\Domain\Catalog\Models\SystemTone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SystemTone>
 */
class SystemToneFactory extends Factory
{
    protected $model = SystemTone::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'description' => fake()->sentence(),
            'style_instructions' => fake()->paragraph(),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
