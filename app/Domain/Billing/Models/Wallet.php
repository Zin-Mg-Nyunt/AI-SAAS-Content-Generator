<?php

namespace App\Domain\Billing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's credits (HLD C2, C3). Created with the user. Only CreditLedger (balance) and,
 * from phase 7, ReservationService (reserved) change it, under a row lock.
 */
class Wallet extends Model
{
    public const CREATED_AT = null;

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    /** @var array<string, mixed> */
    protected $attributes = ['balance' => 0, 'reserved' => 0];

    public function available(): int
    {
        return $this->balance - $this->reserved;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['balance' => 'integer', 'reserved' => 'integer'];
    }
}
