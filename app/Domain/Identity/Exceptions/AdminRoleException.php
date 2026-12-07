<?php

namespace App\Domain\Identity\Exceptions;

use RuntimeException;

/** A refused superadmin operation. The message is safe to show to the operator. */
class AdminRoleException extends RuntimeException
{
    public static function notAnAdmin(): self
    {
        return new self('This account is not a superadmin.');
    }
}
