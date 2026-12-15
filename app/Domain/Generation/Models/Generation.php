<?php

namespace App\Domain\Generation\Models;

use App\Domain\Billing\Models\CreditReservation;
use App\Domain\Catalog\Models\Template;
use App\Domain\Content\Models\Content;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Enums\ToneType;
use App\Domain\Generation\GenerationEvents;
use App\Models\User;
use Carbon\CarbonInterface;
use Database\Factories\GenerationFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One generation request and its operational state (HLD C2, B2.1). Never holds generated or partial
 * text. The prompt, the snapshot (template system prompt, tone sample) and `claim_token` are never
 * serialised.
 *
 * @property string $id
 * @property int $user_id
 * @property GenerationStatus $status
 * @property ToneType $tone_type
 * @property array<string, mixed> $snapshot
 * @property int|null $active_user_id
 * @property CarbonInterface|null $queued_at
 * @property CarbonInterface|null $ended_at
 * @property CarbonInterface|null $heartbeat_at
 * @property CarbonInterface|null $completed_at
 * @property string|null $model_id
 * @property string $language
 * @property int|null $provider_model_id
 * @property int|null $template_id
 */
#[UseFactory(GenerationFactory::class)]
class Generation extends Model
{
    /** @use HasFactory<GenerationFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'user_id', 'template_id', 'tone_type', 'tone_id', 'language', 'provider_model_id', 'prompt', 'snapshot', 'status',
        'finish_reason', 'model_id', 'max_output_tokens', 'active_user_id', 'client_request_id',
        'queued_at', 'started_at', 'first_token_at', 'completed_at', 'ended_at',
        'outcome_acknowledged_at', 'heartbeat_at', 'failure_code', 'claim_token', 'claimed_at',
        'provider_call_started_at',
    ];

    protected $hidden = ['prompt', 'claim_token', 'snapshot'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'tone_type' => ToneType::class,
            'snapshot' => 'array',
            'max_output_tokens' => 'integer',
            'queued_at' => 'datetime',
            'started_at' => 'datetime',
            'first_token_at' => 'datetime',
            'completed_at' => 'datetime',
            'ended_at' => 'datetime',
            'outcome_acknowledged_at' => 'datetime',
            'heartbeat_at' => 'datetime',
            'claimed_at' => 'datetime',
            'provider_call_started_at' => 'datetime',
        ];
    }

    /** Why a Failed generation failed, in words for its user (D-072); null for any other status. */
    public function failureMessage(): ?string
    {
        return $this->status === GenerationStatus::Failed
            ? GenerationEvents::failureMessage((string) $this->getAttribute('failure_code'))
            : null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Template, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    /**
     * @return HasOne<CreditReservation, $this>
     */
    public function reservation(): HasOne
    {
        return $this->hasOne(CreditReservation::class);
    }

    /**
     * @return HasOne<Content, $this>
     */
    public function content(): HasOne
    {
        return $this->hasOne(Content::class);
    }

    /**
     * @return HasMany<GenerationAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(GenerationAttempt::class);
    }

    /**
     * @return HasMany<GenerationStreamChunk, $this>
     */
    public function chunks(): HasMany
    {
        return $this->hasMany(GenerationStreamChunk::class);
    }
}
