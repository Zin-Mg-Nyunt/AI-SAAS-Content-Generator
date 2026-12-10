<?php

namespace Database\Factories;

use App\Domain\Content\Models\Content;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Content>
 */
class ContentFactory extends Factory
{
    protected $model = Content::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $text = fake()->paragraph();

        return [
            'generation_id' => Generation::factory()->ended(GenerationStatus::Completed),
            'user_id' => fn (array $attributes) => Generation::query()->whereKey($attributes['generation_id'])->value('user_id'),
            'title' => fake()->sentence(),
            'template_snapshot' => ['name' => 'Blog Article Writer'],
            'tone_snapshot' => ['name' => 'Professional'],
            'language' => 'en',
            'content_html' => "<p>{$text}</p>",
            'content_text' => $text,
        ];
    }
}
