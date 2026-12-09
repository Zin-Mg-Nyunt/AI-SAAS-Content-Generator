<?php

namespace App\Domain\Providers\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A concurrency slot held by one generation (HLD C4.5). An expired lease is ignored, so a crashed
 * worker frees its slot on its own.
 */
class ProviderLease extends Model
{
    public $timestamps = false;

    protected $fillable = ['provider_model_id', 'generation_id', 'expires_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }
}
