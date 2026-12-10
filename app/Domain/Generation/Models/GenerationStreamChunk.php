<?php

namespace App\Domain\Generation\Models;

use App\Domain\Generation\Enums\StreamEventType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One temporary stream event, for delivery and replay only (HLD C6, C6.2). Primary key
 * (generation_id, seq): written and read through the query builder or relations, never by key.
 *
 * @property string $generation_id
 * @property int $seq
 * @property StreamEventType $type
 * @property string|null $payload
 */
class GenerationStreamChunk extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = null;

    protected $fillable = ['generation_id', 'seq', 'attempt_no', 'type', 'payload'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'seq' => 'integer',
            'type' => StreamEventType::class,
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Generation, $this>
     */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }
}
