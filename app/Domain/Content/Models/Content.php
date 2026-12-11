<?php

namespace App\Domain\Content\Models;

use App\Domain\Generation\Models\Generation;
use App\Models\User;
use Database\Factories\ContentFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Saved output of a Completed generation, the user's history (HLD B4.1, C2). Admins never read it
 * (HLD G-9). Template and tone are kept as snapshots, so history survives their deletion.
 *
 * @property string $title
 * @property array<string, mixed> $template_snapshot
 * @property array<string, mixed> $tone_snapshot
 * @property string $language
 * @property string $content_html
 * @property string $content_text
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[UseFactory(ContentFactory::class)]
class Content extends Model
{
    /** @use HasFactory<ContentFactory> */
    use HasFactory, HasUlids;

    protected $table = 'contents';

    protected $fillable = [
        'user_id', 'generation_id', 'title', 'template_snapshot', 'tone_snapshot', 'language',
        'content_html', 'content_text',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['template_snapshot' => 'array', 'tone_snapshot' => 'array'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Generation, $this>
     */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }
}
