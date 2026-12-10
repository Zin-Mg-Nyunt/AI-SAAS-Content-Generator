<?php

namespace App\Domain\Billing\Enums;

/** A reservation is finalised or released exactly once (HLD B3.1). */
enum ReservationStatus: string
{
    case Reserved = 'reserved';
    case Finalized = 'finalized';
    case Released = 'released';
}
