<?php

namespace App\Domain\Identity\Enums;

enum SuspensionType: string
{
    case Temporary = 'temporary';
    case Permanent = 'permanent';
}
