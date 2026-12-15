<?php

namespace Database\Factories;

use App\Domain\Billing\Enums\CreditOutcome;
use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Models\CreditPackage;
use App\Domain\Billing\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A pending test-mode payment with an open session.
 *
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'package_id' => CreditPackage::factory(),
            'package_snapshot' => ['name' => 'Starter', 'credits' => 50, 'price_cents' => 499, 'currency' => 'usd'],
            'credits' => 50,
            'amount_cents' => 499,
            'currency' => 'usd',
            'purchase_request_id' => fn () => (string) Str::uuid(),
            'livemode' => false,
            'stripe_session_id' => fn () => 'cs_test_'.Str::random(24),
            'expires_at' => now()->addMinutes(30),
        ];
    }

    public function paid(): static
    {
        return $this->afterMaking(function (Payment $payment): void {
            $payment->forceFill([
                'status' => PaymentStatus::Paid,
                'credit_outcome' => CreditOutcome::Granted,
                'paid_at' => now(),
                'credited_at' => now(),
            ]);
        });
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => ['status' => PaymentStatus::Failed]);
    }
}
