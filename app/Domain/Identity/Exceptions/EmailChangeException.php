<?php

namespace App\Domain\Identity\Exceptions;

use RuntimeException;

/** A refused email-change confirmation. The message is safe to show to the person who clicked. */
class EmailChangeException extends RuntimeException
{
    private bool $emailInUse = false;

    public static function invalidLink(): self
    {
        return new self('This email change link is not valid. Request a new one from Settings.');
    }

    public static function expiredLink(): self
    {
        return new self('This email change link has expired. Request a new one from Settings.');
    }

    public static function emailInUse(): self
    {
        $exception = new self('This email address is now used by another account.');
        $exception->emailInUse = true;

        return $exception;
    }

    public static function accountUnavailable(): self
    {
        return new self('This account can’t change its email address.');
    }

    public function isEmailInUse(): bool
    {
        return $this->emailInUse;
    }
}
