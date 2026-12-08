<?php

namespace Database\Factories;

use App\Domain\Support\Enums\ContactMessageStatus;
use App\Domain\Support\Models\ContactMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactMessage>
 */
class ContactMessageFactory extends Factory
{
    protected $model = ContactMessage::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->safeEmail(),
            'subject' => fake()->sentence(4),
            'message' => fake()->paragraph(),
            'status' => ContactMessageStatus::New,
            'ip_hash' => hash('sha256', fake()->ipv4()),
        ];
    }

    public function read(): static
    {
        return $this->state(fn (array $attributes) => ['status' => ContactMessageStatus::Read]);
    }
}
