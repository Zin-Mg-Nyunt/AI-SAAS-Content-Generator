<?php

namespace Database\Factories;

use App\Domain\Catalog\Models\Template;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Enums\ToneType;
use App\Domain\Generation\Models\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Queued by default. `active_user_id` follows the status, as the database CHECK requires.
 *
 * @extends Factory<Generation>
 */
class GenerationFactory extends Factory
{
    protected $model = Generation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'template_id' => Template::factory(),
            'tone_type' => ToneType::System,
            'tone_id' => null,
            'language' => 'en',
            'prompt' => fake()->sentence(),
            'snapshot' => [
                'template' => ['id' => 1, 'name' => 'Blog Article Writer', 'slug' => 'blog-article-writer', 'icon' => 'pen-line', 'system_prompt' => 'Write a blog article.'],
                'tone' => ['type' => 'system', 'id' => 1, 'name' => 'Professional', 'style_instructions' => 'Be precise.', 'sample_content' => null],
                'cost' => 1,
            ],
            'status' => GenerationStatus::Queued,
            'active_user_id' => fn (array $attributes) => $attributes['user_id'],
            'client_request_id' => (string) Str::uuid(),
            'queued_at' => now(),
        ];
    }

    /**
     * An ended generation: sets `ended_at` and clears `active_user_id`.
     */
    public function ended(GenerationStatus $status = GenerationStatus::Completed): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
            'active_user_id' => null,
            'ended_at' => now(),
        ]);
    }

    public function processing(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => GenerationStatus::Processing,
            'claim_token' => Str::random(40),
            'claimed_at' => now(),
            'heartbeat_at' => now(),
        ]);
    }

    public function streaming(): static
    {
        return $this->processing()->state(fn (array $attributes) => [
            'status' => GenerationStatus::Streaming,
            'first_token_at' => now(),
        ]);
    }
}
