<?php

namespace App\Domain\Providers\Models;

use Database\Factories\AiProviderFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A provider account such as Google Gemini (HLD C2, C4.2). The credentials are encrypted at rest
 * and hidden from serialisation: they are read only inside the worker.
 *
 * @property array<string, string>|null $credentials
 */
#[UseFactory(AiProviderFactory::class)]
class AiProvider extends Model
{
    /** @use HasFactory<AiProviderFactory> */
    use HasFactory;

    protected $fillable = ['driver', 'label', 'credentials', 'base_url', 'is_enabled', 'priority'];

    /** @var list<string> */
    protected $hidden = ['credentials'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'is_enabled' => 'boolean',
            'priority' => 'integer',
        ];
    }

    /**
     * @return HasMany<AiProviderModel, $this>
     */
    public function models(): HasMany
    {
        return $this->hasMany(AiProviderModel::class, 'provider_id');
    }
}
