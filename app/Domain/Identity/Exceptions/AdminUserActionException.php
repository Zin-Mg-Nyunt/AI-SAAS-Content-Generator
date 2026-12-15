<?php

namespace App\Domain\Identity\Exceptions;

use RuntimeException;

/** An admin user action the rules refuse (HLD B5.3, B5.4, D-039); the message is shown as is. */
class AdminUserActionException extends RuntimeException
{
    public static function superAdmin(): self
    {
        return new self("A superadmin account can't be suspended or deleted.");
    }

    public static function deleted(): self
    {
        return new self('This account was deleted.');
    }

    public static function endInPast(): self
    {
        return new self('Choose an end date and time in the future.');
    }

    public static function notSuspended(): self
    {
        return new self("This account isn't suspended.");
    }
}
