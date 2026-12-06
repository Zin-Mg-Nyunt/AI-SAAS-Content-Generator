<?php

namespace App\Domain\Identity\Enums;

enum UserRole: string
{
    case User = 'user';
    case SuperAdmin = 'superadmin';
}
