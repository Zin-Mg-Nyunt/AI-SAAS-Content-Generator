<?php

namespace App\Domain\Generation\Enums;

/** Test attempts (admin Test Connection) are kept out of user metrics (HLD C4.4). */
enum AttemptPurpose: string
{
    case User = 'user';
    case Test = 'test';
}
