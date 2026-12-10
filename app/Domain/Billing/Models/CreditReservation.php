<?php

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Enums\ReservationStatus;
use App\Domain\Generation\Models\Generation;
use App\Models\User;
use Database\Factories\CreditReservationFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A credit held for one generation (HLD B3.1). Changed only by ReservationService, under the
 * user -> wallet -> generation -> reservation lock order (HLD C3).
 *
 * @property ReservationStatus $status
 * @property int $amount
 */
#[UseFactory(CreditReservationFactory::class)]
class CreditReservation extends Model
{
    /** @use HasFactory<CreditReservationFactory> */
    use HasFactory;

    protected $fillable = ['generation_id', 'user_id', 'amount', 'status'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'status' => ReservationStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Generation, $this>
     */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
