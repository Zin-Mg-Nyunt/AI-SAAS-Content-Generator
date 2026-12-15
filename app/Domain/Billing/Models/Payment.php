<?php

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Enums\CreditOutcome;
use App\Domain\Billing\Enums\PaymentStatus;
use App\Models\User;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One intended purchase (HLD B3.2, B3.3). Only the checkout creates it and only the verified
 * webhook marks it Paid; nothing in it is ever taken from the browser except the package id and
 * the purchase request id.
 *
 * @property int $user_id
 * @property int $package_id
 * @property array{name: string, credits: int, price_cents: int, currency: string} $package_snapshot
 * @property int $credits
 * @property int $amount_cents
 * @property string $currency
 * @property PaymentStatus $status
 * @property string $purchase_request_id
 * @property string|null $stripe_session_id
 * @property string|null $stripe_payment_intent_id
 * @property bool $livemode
 * @property CreditOutcome|null $credit_outcome
 * @property Carbon|null $paid_at
 * @property Carbon|null $credited_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $stripe_paid_detected_at
 * @property Carbon|null $created_at
 */
#[UseFactory(PaymentFactory::class)]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id', 'package_id', 'package_snapshot', 'credits', 'amount_cents', 'currency',
        'status', 'purchase_request_id', 'livemode', 'stripe_session_id', 'expires_at',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'package_snapshot' => 'array',
            'credits' => 'integer',
            'amount_cents' => 'integer',
            'status' => PaymentStatus::class,
            'credit_outcome' => CreditOutcome::class,
            'livemode' => 'boolean',
            'paid_at' => 'datetime',
            'credited_at' => 'datetime',
            'expires_at' => 'datetime',
            'stripe_paid_detected_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The package may since have been retired; the snapshot is what was bought.
     *
     * @return BelongsTo<CreditPackage, $this>
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(CreditPackage::class, 'package_id')->withTrashed();
    }
}
