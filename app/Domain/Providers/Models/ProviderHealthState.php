<?php

namespace App\Domain\Providers\Models;

use App\Domain\Providers\Enums\HealthStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The current health of one model (HLD C4.4). One row per model; written only by the health service.
 *
 * @property HealthStatus $status
 * @property int $provider_model_id
 * @property CarbonInterface|null $cooldown_until
 * @property CarbonInterface|null $last_observed_at
 * @property CarbonInterface|null $last_success_at
 * @property CarbonInterface|null $last_failure_at
 * @property CarbonInterface $status_since
 * @property int $consecutive_failures
 * @property int $cooldown_level
 */
class ProviderHealthState extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'provider_model_id';

    public $incrementing = false;

    protected $fillable = [
        'provider_model_id', 'status', 'consecutive_failures', 'cooldown_until', 'cooldown_level',
        'last_success_at', 'last_failure_at', 'last_observed_at', 'status_since',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => HealthStatus::class,
            'consecutive_failures' => 'integer',
            'cooldown_level' => 'integer',
            'cooldown_until' => 'datetime',
            'last_success_at' => 'datetime',
            'last_failure_at' => 'datetime',
            'last_observed_at' => 'datetime',
            'status_since' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<AiProviderModel, $this>
     */
    public function model(): BelongsTo
    {
        return $this->belongsTo(AiProviderModel::class, 'provider_model_id');
    }

    /** Shown as "No recent traffic" after this long without a call (HLD C4.4); the status itself stays. */
    public function hasNoRecentTraffic(): bool
    {
        return $this->last_observed_at === null
            || $this->last_observed_at->lt(now()->subMinutes((int) config('ai.health.no_recent_traffic_minutes')));
    }
}
