<?php

namespace App\Domain\Billing;

use App\Domain\Billing\Models\Payment;
use Stripe\Checkout\Session;
use Stripe\Exception\ApiErrorException;
use Stripe\HttpClient\CurlClient;
use Stripe\StripeClient;

/** The Stripe API calls for Checkout Sessions. Never called inside a database transaction. */
class StripeCheckout
{
    /**
     * Opens the payment's session. The idempotency key and parameters depend only on the payment
     * row, so repeating the call returns the same session instead of a second one (HLD B3.3 A).
     * The purchase request id keeps the key unique when a rebuilt database reuses payment ids (D-062).
     *
     * @throws ApiErrorException
     */
    public function create(Payment $payment): Session
    {
        $metadata = ['payment_id' => (string) $payment->id];

        return $this->client()->checkout->sessions->create([
            'mode' => 'payment',
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => $payment->currency,
                    'unit_amount' => $payment->amount_cents,
                    'product_data' => ['name' => "{$payment->package_snapshot['name']} ({$payment->credits} credits)"],
                ],
            ]],
            // USD only (HLD C7.7): Stripe must not convert the price to a local currency.
            'adaptive_pricing' => ['enabled' => false],
            'client_reference_id' => (string) $payment->id,
            'metadata' => $metadata,
            'payment_intent_data' => ['metadata' => $metadata],
            'expires_at' => $payment->expires_at?->getTimestamp(),
            'success_url' => url("/billing?checkout=success&payment={$payment->id}"),
            'cancel_url' => url("/billing?checkout=cancel&payment={$payment->id}"),
        ], ['idempotency_key' => "checkout:{$payment->id}:{$payment->purchase_request_id}"]);
    }

    /**
     * @throws ApiErrorException
     */
    public function find(string $sessionId): Session
    {
        return $this->client()->checkout->sessions->retrieve($sessionId);
    }

    /**
     * @throws ApiErrorException
     */
    public function expire(string $sessionId): Session
    {
        return $this->client()->checkout->sessions->expire($sessionId);
    }

    private function client(): StripeClient
    {
        $seconds = (int) config('billing.stripe_timeout_seconds');
        CurlClient::instance()->setTimeout($seconds);
        CurlClient::instance()->setConnectTimeout($seconds);

        return new StripeClient((string) config('services.stripe.secret'));
    }
}
