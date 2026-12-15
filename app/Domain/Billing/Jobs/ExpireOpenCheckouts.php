<?php

namespace App\Domain\Billing\Jobs;

use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\StripeCheckout;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\InvalidRequestException;

/**
 * After an account deletion commits, asks Stripe to expire the user's open Checkout Sessions
 * (HLD B3.5 step 2), outside any database lock. Stripe's state decides what happens next: the
 * payment stays Pending until the webhook or reconciliation reports it. An expire refused
 * because the session is already complete or expired is not an error.
 */
class ExpireOpenCheckouts implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** HLD B3.5: retry up to 3 times on network errors. */
    public int $tries = 3;

    public function __construct(public int $userId) {}

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(StripeCheckout $stripe): void
    {
        $sessionIds = Payment::query()
            ->where('user_id', $this->userId)
            ->where('status', PaymentStatus::Pending->value)
            ->whereNotNull('stripe_session_id')
            ->pluck('stripe_session_id');

        foreach ($sessionIds as $sessionId) {
            try {
                $stripe->expire((string) $sessionId);
            } catch (InvalidRequestException $exception) {
                // Already complete or expired: the webhook path records it (B3.5 steps 3–4).
                Log::info('Checkout session could not be expired after account deletion.', [
                    'session_id' => $sessionId,
                    'stripe_code' => $exception->getStripeCode(),
                ]);
            }
        }
    }
}
