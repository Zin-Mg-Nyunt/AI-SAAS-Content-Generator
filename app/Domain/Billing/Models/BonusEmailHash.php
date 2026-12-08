<?php

namespace App\Domain\Billing\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Keyed hash of an email that already received the signup bonus (HLD B1.4, F-Q1). It has no
 * link to any account and is never shown to admins.
 */
class BonusEmailHash extends Model
{
    public const UPDATED_AT = null;

    protected $primaryKey = 'email_hash';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['email_hash'];
}
