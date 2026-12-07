<?php

namespace Database\Factories;

use App\Domain\Identity\Enums\LoginEventType;
use App\Domain\Identity\Models\LoginEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoginEvent>
 */
class LoginEventFactory extends Factory
{
    protected $model = LoginEvent::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => LoginEventType::Login,
            'ip' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
        ];
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => ['type' => LoginEventType::Failed]);
    }
}
