<?php

namespace Database\Factories;

use App\Domain\Billing\Enums\ReservationStatus;
use App\Domain\Billing\Models\CreditReservation;
use App\Domain\Generation\Models\Generation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CreditReservation>
 */
class CreditReservationFactory extends Factory
{
    protected $model = CreditReservation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'generation_id' => Generation::factory(),
            'user_id' => fn (array $attributes) => Generation::query()->whereKey($attributes['generation_id'])->value('user_id'),
            'amount' => 1,
            'status' => ReservationStatus::Reserved,
        ];
    }
}
