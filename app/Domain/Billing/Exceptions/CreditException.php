<?php

namespace App\Domain\Billing\Exceptions;

use RuntimeException;

/** A refused credit change. Nothing was written; the message is safe to show. */
class CreditException extends RuntimeException
{
    public static function accountDeleted(): self
    {
        return new self('A deleted account cannot gain credits.');
    }

    public static function insufficientCredits(): self
    {
        return new self('The account does not have enough available credits.');
    }

    public static function invalidAmount(): self
    {
        return new self('The amount is not valid for this credit change.');
    }

    public static function reasonRequired(): self
    {
        return new self('A reason is required.');
    }

    public static function reservationsOpen(): self
    {
        return new self('Open reservations must be released first.');
    }
}
