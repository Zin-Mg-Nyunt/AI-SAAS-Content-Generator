<?php

namespace App\Domain\Providers\Models;

use App\Domain\Providers\Enums\HealthStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * One health status change, kept as cooldown history (HLD C2). Insert-only.
 *
 * @property int $id
 * @property HealthStatus $from_status
 * @property HealthStatus $to_status
 * @property string $reason
 * @property CarbonInterface|null $cooldown_until
 * @property CarbonInterface $created_at
 */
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
