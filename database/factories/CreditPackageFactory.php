<?php

namespace Database\Factories;

use App\Domain\Billing\Models\CreditPackage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CreditPackage>
 */
class CreditPackageFactory extends Factory
{
    protected $model = CreditPackage::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'credits' => 50,
            'price_cents' => 499,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
