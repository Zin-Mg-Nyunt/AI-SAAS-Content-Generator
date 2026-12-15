<?php

namespace App\Domain\Billing\Models;

use App\Domain\Catalog\Observers\ClearLandingCache;
use Database\Factories\CreditPackageFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Soft deleted so that past payments keep their package. */
#[ObservedBy(ClearLandingCache::class)]
#[UseFactory(CreditPackageFactory::class)]
class CreditPackage extends Model
{
    /** @use HasFactory<CreditPackageFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'credits', 'price_cents', 'currency', 'is_active', 'is_highlighted', 'sort_order'];

    /** @var array<string, mixed> */
    protected $attributes = ['currency' => 'usd'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'credits' => 'integer',
            'price_cents' => 'integer',
            'is_highlighted' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'package_id');
    }
}
