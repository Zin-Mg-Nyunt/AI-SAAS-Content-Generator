<?php

namespace App\Domain\Identity\Exceptions;

use RuntimeException;

class AccountDeletionException extends RuntimeException
{
    public static function superAdmin(): self
    {
        return new self('A superadmin account cannot be deleted.');
    }
}
