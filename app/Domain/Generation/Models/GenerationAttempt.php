<?php

namespace App\Domain\Generation\Models;

use App\Domain\Generation\Enums\AttemptOutcome;
use App\Domain\Generation\Enums\AttemptPurpose;
use App\Domain\Providers\Enums\ErrorClass;
use App\Domain\Providers\Models\AiProviderModel;
use Database\Factories\GenerationAttemptFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One provider call, for monitoring (HLD C2). `generation_id` is null for admin test calls.
 *
 * @property int $id
 * @property string|null $generation_id
 * @property int $provider_model_id
 * @property AttemptOutcome|null $outcome
 * @property int|null $first_token_ms
 * @property int|null $input_tokens
 * @property int|null $output_tokens
 * @property string|null $error_class
 */
#[UseFactory(GenerationAttemptFactory::class)]
class GenerationAttempt extends Model
{
    /** @use HasFactory<GenerationAttemptFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'generation_id', 'provider_model_id', 'attempt_no', 'purpose', 'started_at', 'first_token_ms',
        'total_ms', 'outcome', 'finish_reason', 'error_class', 'http_status', 'input_tokens',
        'output_tokens', 'message',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purpose' => AttemptPurpose::class,
            'outcome' => AttemptOutcome::class,
            'error_class' => ErrorClass::class,
            'started_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Generation, $this>
     */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }

    /**
     * @return BelongsTo<AiProviderModel, $this>
     */
    public function providerModel(): BelongsTo
    {
        return $this->belongsTo(AiProviderModel::class, 'provider_model_id');
    }
}
