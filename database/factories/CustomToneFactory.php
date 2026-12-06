<?php

namespace Database\Factories;

use App\Domain\Catalog\Models\CustomTone;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomTone>
 */
class CustomToneFactory extends Factory
{
    protected $model = CustomTone::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->words(2, true),
            'sample_content' => fake()->paragraph(),
        ];
    }
}
