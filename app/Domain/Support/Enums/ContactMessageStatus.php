<?php

namespace App\Domain\Support\Enums;

enum ContactMessageStatus: string
{
    case New = 'new';
    case Read = 'read';
}
