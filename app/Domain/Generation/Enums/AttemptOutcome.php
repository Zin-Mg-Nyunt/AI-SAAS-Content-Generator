<?php

namespace App\Domain\Generation\Enums;

/** How one provider call ended, for monitoring (HLD C2 generation_attempts). */
enum AttemptOutcome: string
{
    case Completed = 'completed';
    case Incomplete = 'incomplete';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
}
