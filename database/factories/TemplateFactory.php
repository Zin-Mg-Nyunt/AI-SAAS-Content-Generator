<?php

namespace Database\Factories;

use App\Domain\Catalog\Models\Template;
use App\Domain\Catalog\Models\TemplateCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Template>
 */
class TemplateFactory extends Factory
{
    protected $model = Template::class;

    public function definition(): array
    {
        return [
            'category_id' => TemplateCategory::factory(),
            'name' => $name = fake()->unique()->words(3, true),
            'slug' => Str::slug($name),
            'description' => fake()->sentence(),
            'icon' => 'FileText',
            'system_prompt' => fake()->paragraph(),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
