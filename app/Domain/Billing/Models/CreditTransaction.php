<?php

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Enums\CreditTransactionType;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One insert-only ledger row (HLD C2, C3). Written only by CreditLedger; never updated or
 * deleted, so the history and the balance always agree.
 *
 * @property int $id
 * @property CreditTransactionType $type
 * @property int $amount
 * @property int $balance_after
 * @property string|null $reference_type
 * @property string|null $reference_id
 * @property string|null $reason
 * @property Carbon|null $created_at
 */
class CreditTransaction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'type', 'amount', 'balance_before', 'balance_after',
        'reference_type', 'reference_id', 'admin_id', 'reason',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Ledger rows are insert-only.'));
        static::deleting(fn () => throw new LogicException('Ledger rows are insert-only.'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The admin of an adjustment (HLD B5.3).
     *
     * @return BelongsTo<User, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CreditTransactionType::class,
            'amount' => 'integer',
            'balance_before' => 'integer',
            'balance_after' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
