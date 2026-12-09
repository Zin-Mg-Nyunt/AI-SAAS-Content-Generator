<?php

namespace App\Domain\Providers\Models;

use App\Domain\Providers\Enums\HealthStatus;
use Illuminate\Database\Eloquent\Model;

/** One health status change, kept as cooldown history (HLD C2). Insert-only. */
class ProviderHealthEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['provider_model_id', 'from_status', 'to_status', 'reason', 'cooldown_until'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_status' => HealthStatus::class,
            'to_status' => HealthStatus::class,
            'cooldown_until' => 'datetime',
        ];
    }
}
