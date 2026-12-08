<?php

namespace App\Domain\Billing\Enums;

/** Ledger row types (HLD C2). Only CreditLedger writes them. */
enum CreditTransactionType: string
{
    case SignupBonus = 'signup_bonus';
    case Generation = 'generation';
    case GenerationCancelled = 'generation_cancelled';
    case Purchase = 'purchase';
    case AdminAdjustment = 'admin_adjustment';
    case AccountDeletionForfeit = 'account_deletion_forfeit';
}
