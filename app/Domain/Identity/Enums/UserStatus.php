<?php

namespace App\Domain\Identity\Enums;

/** Suspension is not a status: see suspended_until and suspended_permanently. */
enum UserStatus: string
{
    case Active = 'active';
    case Deleted = 'deleted';
}
