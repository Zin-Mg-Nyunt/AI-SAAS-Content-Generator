<?php

namespace App\Domain\Billing\Enums;

enum SignupBonusOutcome: string
{
    /** The bonus was added now. */
    case Granted = 'granted';

    /** This email already received a bonus on some account (HLD F-Q1). */
    case Unavailable = 'unavailable';

    /** Nothing to do: already granted, a superadmin (D-042), or the bonus setting is 0. */
    case NotOffered = 'not_offered';
}
