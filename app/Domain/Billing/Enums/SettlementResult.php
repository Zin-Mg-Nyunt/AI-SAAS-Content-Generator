<?php

namespace App\Domain\Billing\Enums;

/** What settling a payment that Stripe reports as paid came to (HLD B3.3 C, B3.5). */
enum SettlementResult
{
    case Credited;
    case AlreadyPaid;
    case Mismatch;
    case AlreadyFailed;
    case AccountDeleted;

    /** What an operator must look into, if anything. */
    public function problem(): ?string
    {
        return match ($this) {
            self::Credited, self::AlreadyPaid => null,
            self::Mismatch => 'Stripe payment does not match the purchase',
            self::AlreadyFailed => 'Stripe payment received for a failed purchase',
            self::AccountDeleted => 'Payment received for a deleted account',
        };
    }
}
