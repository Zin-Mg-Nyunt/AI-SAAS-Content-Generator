<?php

namespace App\Domain\Billing\Enums;

/** What a received payment did to the user's credits (HLD B3.5). */
enum CreditOutcome: string
{
    case Granted = 'granted';
    case NotGrantedAccountDeleted = 'not_granted_account_deleted';
}
