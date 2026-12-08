<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Observers\ClearLandingCache;
use Database\Factories\TemplateFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The system prompt is never sent to users. */
#[ObservedBy(ClearLandingCache::class)]
#[UseFactory(TemplateFactory::class)]
class Template extends Model
{
    /** @use HasFactory<TemplateFactory> */
    use HasFactory;

    protected $fillable = ['category_id', 'name', 'slug', 'description', 'icon', 'system_prompt', 'is_active', 'sort_order'];

    /** @var list<string> */
    protected $hidden = ['system_prompt'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<TemplateCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(TemplateCategory::class, 'category_id');
    }
}
