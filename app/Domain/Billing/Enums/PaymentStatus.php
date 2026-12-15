<?php

namespace App\Domain\Billing\Enums;

/** The MVP has no refunded state (HLD B3.4). */
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
}
