<?php

namespace App\Domain\Providers\Models;

use Database\Factories\AiProviderModelFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One model of a provider (HLD C2, C4.2). `max_output_tokens` is developer config, not stored here.
 * The three limits are typed in by the admin from the provider's console; null means "not set".
 *
 * @property list<string> $languages
 */
#[UseFactory(AiProviderModelFactory::class)]
class AiProviderModel extends Model
{
    /** @use HasFactory<AiProviderModelFactory> */
    use HasFactory;

    protected $fillable = [
        'model_id', 'label', 'is_enabled', 'is_active_for_generation', 'priority', 'max_concurrency',
        'rpm_limit', 'tpm_limit', 'rpd_limit', 'first_token_timeout_s', 'languages',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'is_active_for_generation' => 'boolean',
            'priority' => 'integer',
            'max_concurrency' => 'integer',
            'rpm_limit' => 'integer',
            'tpm_limit' => 'integer',
            'rpd_limit' => 'integer',
            'first_token_timeout_s' => 'integer',
            'languages' => 'array',
        ];
    }

    /**
     * @return BelongsTo<AiProvider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'provider_id');
    }

    /**
     * @return HasOne<ProviderHealthState, $this>
     */
    public function healthState(): HasOne
    {
        return $this->hasOne(ProviderHealthState::class, 'provider_model_id');
    }

    /**
     * @return HasMany<ProviderHealthEvent, $this>
     */
    public function healthEvents(): HasMany
    {
        return $this->hasMany(ProviderHealthEvent::class, 'provider_model_id');
    }

    /**
     * @return HasMany<ProviderLease, $this>
     */
    public function leases(): HasMany
    {
        return $this->hasMany(ProviderLease::class, 'provider_model_id');
    }
}
