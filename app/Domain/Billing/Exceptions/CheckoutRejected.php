<?php

namespace App\Domain\Billing\Exceptions;

use RuntimeException;

/** A purchase that did not reach Stripe's payment page (HLD B3.2, B3.3). */
class CheckoutRejected extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status,
    ) {
        parent::__construct($message);
    }

    /** Maintenance blocks purchases for everyone, admins included (HLD G-35). */
    public static function maintenance(string $message): self
    {
        return new self('maintenance', $message, 423);
    }

    public static function accountUnavailable(string $message): self
    {
        return new self('account_unavailable', $message, 403);
    }

    /** The Stripe keys are not set. */
    public static function notConfigured(): self
    {
        return new self('payments_unavailable', "Purchases aren't available right now.", 503);
    }

    /** Stripe did not answer; the same attempt may be retried. */
    public static function stripeUnavailable(): self
    {
        return new self('stripe_unavailable', "We couldn't reach Stripe. You haven't been charged. Please try again.", 502);
    }

    public static function alreadyComplete(): self
    {
        return new self('purchase_complete', 'This purchase is already complete.', 409);
    }

    /** The attempt can't continue: the page starts a new one, with a new purchase_request_id. */
    public static function ended(): self
    {
        return new self('purchase_ended', 'This checkout has ended. Please start a new purchase.', 409);
    }

    /**
     * @return array{code: string, message: string}
     */
    public function body(): array
    {
        return ['code' => $this->errorCode, 'message' => $this->getMessage()];
    }
}
