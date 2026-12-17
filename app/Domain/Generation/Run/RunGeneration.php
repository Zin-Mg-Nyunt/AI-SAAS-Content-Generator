<?php

namespace App\Domain\Generation\Run;

use App\Domain\Billing\ReservationService;
use App\Domain\Content\ContentRenderer;
use App\Domain\Content\GeneratedContentSanitizer;
use App\Domain\Content\HtmlToText;
use App\Domain\Content\Models\Content;
use App\Domain\Generation\Enums\AttemptOutcome;
use App\Domain\Generation\Enums\AttemptPurpose;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Enums\StreamEventType;
use App\Domain\Generation\GenerationEvents;
use App\Domain\Generation\GenerationLifecycle;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Models\GenerationAttempt;
use App\Domain\Generation\PromptBuilder;
use App\Domain\Providers\Contracts\AiProviderDriver;
use App\Domain\Providers\Data\GenerationPrompt;
use App\Domain\Providers\Data\ProviderModelConfig;
use App\Domain\Providers\Data\ProviderResult;
use App\Domain\Providers\Data\SlotDecision;
use App\Domain\Providers\Enums\ErrorClass;
use App\Domain\Providers\Enums\FinishKind;
use App\Domain\Providers\Exceptions\ProviderNotConfigured;
use App\Domain\Providers\Exceptions\StreamStopped;
use App\Domain\Providers\Models\AiProviderModel;
use App\Domain\Providers\ProviderHealthService;
use App\Domain\Providers\ProviderRegistry;
use App\Domain\Providers\ProviderSlots;
use App\Domain\Support\ErrorSanitizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * One delivery of a generation job (HLD C5, C5.1, B2.1 steps 6-8, B2.2). At most one provider
 * call per generation, guaranteed by persistent state on the row:
 *
 * 1. Only a `queued` generation is worked on; anything else exits (duplicate delivery, cancel).
 * 2. Queue Wait Expiry; then fairness (an older queued generation for the same model goes first)
 *    and the chosen model's capacity (ProviderSlots). Waiting is a release, never an attempt.
 * 3. One transaction: take the slot (lease + rate windows) and claim (`queued -> processing WHERE
 *    status = queued`, claim token). If the claim changes no row, the slot is rolled back.
 * 4. Commit the call marker `provider_call_started_at` (conditional on this claim) before the HTTP
 *    request: once set, the call is never sent again.
 * 5. The one streaming call through the driver; WorkerStreamSink accepts and flushes output.
 * 6. Finalise in one transaction (user -> wallet -> generation -> reservation), only while the row
 *    is still this run's: Completed (content + charge + `done`), Incomplete (release +
 *    `incomplete`) or Failed (release + `error`).
 * Then the attempt is recorded, health updated, token usage corrected and the lease freed.
 */
class RunGeneration
{
    public function __construct(
        private GenerationLifecycle $lifecycle,
        private GenerationEvents $events,
        private ReservationService $reservations,
        private PromptBuilder $prompts,
        private ProviderSlots $slots,
        private ProviderRegistry $registry,
        private ProviderHealthService $health,
        private ErrorSanitizer $errorSanitizer,
        private ContentRenderer $renderer,
        private HtmlToText $toText,
        private GeneratedContentSanitizer $generatedSanitizer,
    ) {}

    public function run(string $generationId): RunOutcome
    {
        $generation = Generation::query()->find($generationId);

        if ($generation === null || $generation->status !== GenerationStatus::Queued) {
            return RunOutcome::done('not_queued');
        }

        if ($generation->queued_at !== null && $generation->queued_at->lte(now()->subSeconds((int) config('generation.queue_wait_expiry_seconds')))) {
            $this->lifecycle->expire($generationId);

            return RunOutcome::done('expired');
        }

        $model = AiProviderModel::query()->with('provider')->whereKey($generation->provider_model_id)->first();

        if ($model === null) {
            return RunOutcome::wait('no_model');
        }

        if ($this->hasOlderQueued($generation, $model)) {
            return RunOutcome::wait('older_waiting');
        }

        try {
            $config = ProviderModelConfig::fromModel($model);
            $driver = $this->registry->driver($model->provider->driver);
        } catch (ProviderNotConfigured) {
            return RunOutcome::wait('not_configured');
        }

        $prompt = $this->prompts->build($generation);
        $estimate = ProviderSlots::estimateTokens($prompt->systemText.$prompt->userText, $config->maxOutputTokens);
        $claimToken = Str::random(40);

        try {
            $grant = DB::transaction(function () use ($model, $generationId, $estimate, $claimToken, $config): SlotDecision {
                // The generation row first, then the model slot: a second delivery of the same job
                // waits here instead of holding the model while the winner records its attempt,
                // which deadlocked (D-078).
                $queued = Generation::query()->whereKey($generationId)->lockForUpdate()->value('status');

                if ($queued !== GenerationStatus::Queued) {
                    throw new RuntimeException('claim_lost');
                }

                $grant = $this->slots->acquire($model, ProviderSlots::PURPOSE_USER, $generationId, $estimate);

                if (! $grant->granted) {
                    return $grant;
                }

                $claimed = Generation::query()
                    ->whereKey($generationId)
                    ->where('status', GenerationStatus::Queued->value)
                    ->update([
                        'status' => GenerationStatus::Processing->value,
                        'claim_token' => $claimToken,
                        'claimed_at' => now(),
                        'started_at' => now(),
                        'heartbeat_at' => now(),
                        'model_id' => $config->modelId,
                        'max_output_tokens' => $config->maxOutputTokens,
                    ]);

                if ($claimed !== 1) {
                    throw new RuntimeException('claim_lost');
                }

                return $grant;
            });
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === 'claim_lost') {
                return RunOutcome::done('claim_lost');
            }

            throw $exception;
        }

        if (! $grant->granted) {
            if ($grant->reason === 'too_large') {
                $this->failQueued($generationId);

                return RunOutcome::done('too_large');
            }

            return RunOutcome::wait((string) $grant->reason);
        }

        try {
            return $this->call($generation, $model, $config, $driver, $prompt, $claimToken, $grant);
        } finally {
            if ($grant->leaseId !== null) {
                $this->slots->release($grant->leaseId);
            }
        }
    }

    private function call(
        Generation $generation,
        AiProviderModel $model,
        ProviderModelConfig $config,
        AiProviderDriver $driver,
        GenerationPrompt $prompt,
        string $claimToken,
        SlotDecision $grant,
    ): RunOutcome {
        $marked = Generation::query()
            ->whereKey($generation->id)
            ->where('status', GenerationStatus::Processing->value)
            ->where('claim_token', $claimToken)
            ->update(['provider_call_started_at' => now(), 'heartbeat_at' => now()]);

        if ($marked !== 1) {
            return RunOutcome::done('cancelled_before_call');
        }

        $attempt = GenerationAttempt::query()->create([
            'generation_id' => $generation->id,
            'provider_model_id' => $model->id,
            'attempt_no' => 1,
            'purpose' => AttemptPurpose::User,
            'started_at' => now(),
        ]);

        $sink = new WorkerStreamSink($generation->id, $claimToken, $this->events);
        $started = (int) now()->getPreciseTimestamp(3);

        try {
            $result = $driver->stream($prompt, $config, $sink);
            $sink->flush();
        } catch (StreamStopped) {
            $status = Generation::query()->whereKey($generation->id)->value('status');
            $attempt->forceFill([
                'outcome' => $status === GenerationStatus::Cancelled ? AttemptOutcome::Cancelled : AttemptOutcome::Failed,
                'total_ms' => (int) now()->getPreciseTimestamp(3) - $started,
                'message' => 'stopped',
            ])->save();

            return RunOutcome::done('stopped');
        }

        [$status, $failureCode] = $this->classify($result, $sink);
        $finalised = $this->finalise($generation->id, $claimToken, $status, $failureCode, $result, $sink);

        $attempt->forceFill([
            'outcome' => $finalised ? match ($status) {
                GenerationStatus::Completed => AttemptOutcome::Completed,
                GenerationStatus::Incomplete => AttemptOutcome::Incomplete,
                default => AttemptOutcome::Failed,
            } : AttemptOutcome::Cancelled,
            'first_token_ms' => $result->firstTokenMs,
            'total_ms' => $result->totalMs,
            'finish_reason' => $result->rawFinishReason,
            'error_class' => $result->errorClass,
            'http_status' => $result->httpStatus,
            'input_tokens' => $sink->inputTokens ?? $result->inputTokens,
            'output_tokens' => $sink->outputTokens ?? $result->outputTokens,
            'message' => $result->errorCode,
        ])->save();

        if ($finalised && $status === GenerationStatus::Failed) {
            $this->logFailure($generation->id, $model->id, (string) $failureCode, $result);
        }

        $this->health->recordResult($model, $result);

        if ($result->inputTokens !== null || $result->outputTokens !== null) {
            $this->slots->correctTokens($model->id, $grant, (int) $result->inputTokens + (int) $result->outputTokens);
        }

        return RunOutcome::done($finalised ? $status->value : 'lost_to_cancel');
    }

    /**
     * Outcome from technical facts only (HLD B2.2).
     *
     * @return array{GenerationStatus, ?string}
     */
    private function classify(ProviderResult $result, WorkerStreamSink $sink): array
    {
        $hasText = trim($sink->acceptedText) !== '';

        return match (true) {
            $result->finish === FinishKind::Completed && $hasText => [GenerationStatus::Completed, null],
            $result->finish === FinishKind::MaxTokens && $hasText => [GenerationStatus::Incomplete, null],
            $result->finish === FinishKind::Completed, $result->finish === FinishKind::MaxTokens => [GenerationStatus::Failed, 'empty_output'],
            $result->finish === FinishKind::Blocked => [GenerationStatus::Failed, 'blocked'],
            default => [GenerationStatus::Failed, $this->failureCode($result, $sink->hasAcceptedOutput())],
        };
    }

    /** The reason the user is told (D-072); each code has its own message in GenerationEvents. */
    private function failureCode(ProviderResult $result, bool $outputStarted): string
    {
        $status = $result->httpStatus;

        return match (true) {
            $result->dailyQuota => 'daily_quota',
            $status === 429 => 'rate_limited',
            $status === 503 => 'provider_busy',
            in_array($status, [408, 504], true) => $outputStarted ? 'interrupted' : 'timeout',
            in_array($status, [401, 402, 403, 404], true) => 'model_unavailable',
            $status !== null && $status >= 500 => 'provider_error',
            $status !== null => 'request_rejected',
            default => match ($result->errorCode) {
                'first_token_timeout' => 'timeout',
                'connect_timeout', 'connection_failed' => 'unreachable',
                'stream_idle_timeout', 'total_timeout' => $outputStarted ? 'interrupted' : 'timeout',
                'stream_ended_early' => $outputStarted ? 'interrupted' : 'empty_output',
                'stream_read_failed' => $outputStarted ? 'interrupted' : 'unreachable',
                'malformed_event', 'unexpected_finish' => 'malformed',
                default => 'provider_error',
            },
        };
    }

    /**
     * Every failed call leaves one line in the log file and in System Errors, with the provider's
     * own words when it gave any. A safety block is a normal answer, not an error.
     */
    private function logFailure(string $generationId, int $modelId, string $failureCode, ProviderResult $result): void
    {
        if ($failureCode === 'blocked') {
            return;
        }

        $reason = $this->providerMessage($result);

        Log::log(
            $result->errorClass === ErrorClass::InvalidRequest ? 'error' : 'warning',
            "Generation failed: {$failureCode}".($reason === null ? '' : ". Provider: {$reason}"),
            [
                'generation_id' => $generationId,
                'provider_model_id' => $modelId,
                'error_class' => $result->errorClass?->value,
                'error_code' => $result->errorCode,
                'http_status' => $result->httpStatus,
            ],
        );
    }

    private function providerMessage(ProviderResult $result): ?string
    {
        return $result->providerMessage === null ? null : $this->errorSanitizer->mask($result->providerMessage, keepNumbers: true);
    }

    private function finalise(string $generationId, string $claimToken, GenerationStatus $status, ?string $failureCode, ProviderResult $result, WorkerStreamSink $sink): bool
    {
        return DB::transaction(function () use ($generationId, $claimToken, $status, $failureCode, $result, $sink): bool {
            [$user, , $generation] = $this->lifecycle->lock($generationId) ?? [null, null, null];

            if ($generation === null || $user === null || $generation->claim_token !== $claimToken || ! $generation->status->isActive()) {
                return false;
            }

            if ($status !== GenerationStatus::Failed && $generation->status !== GenerationStatus::Streaming) {
                return false;
            }

            $finish = ['finish_reason' => $result->rawFinishReason, 'heartbeat_at' => now()];

            if ($status === GenerationStatus::Completed) {
                $snapshot = $generation->snapshot;
                // Markdown -> HTML, then the generated-content allow-list (D-050).
                $html = $this->generatedSanitizer->clean($this->renderer->toHtml($sink->acceptedText));
                $content = Content::query()->create([
                    'user_id' => $generation->user_id,
                    'generation_id' => $generation->id,
                    'title' => (string) $generation->getAttribute('prompt'),
                    'template_snapshot' => array_intersect_key((array) $snapshot['template'], array_flip(['id', 'name', 'slug', 'icon', 'category'])),
                    'tone_snapshot' => array_intersect_key((array) $snapshot['tone'], array_flip(['type', 'id', 'name'])),
                    'language' => $generation->language,
                    'content_html' => $html,
                    'content_text' => $this->toText->convert($html),
                ]);

                $this->reservations->finalise($user, $generation);
                $this->lifecycle->end($generation, GenerationStatus::Completed, [...$finish, 'completed_at' => now()]);
                $this->events->append($generation, StreamEventType::Done, ['content_id' => $content->id]);

                return true;
            }

            $this->reservations->release($generation);

            if ($status === GenerationStatus::Incomplete) {
                $this->lifecycle->end($generation, GenerationStatus::Incomplete, $finish);
                $this->events->append($generation, StreamEventType::Incomplete, ['reason' => 'max_tokens']);

                return true;
            }

            $this->lifecycle->end($generation, GenerationStatus::Failed, [...$finish, 'failure_code' => $failureCode]);
            $this->events->append($generation, StreamEventType::Error, GenerationEvents::errorPayload(
                (string) $failureCode,
                // Other errors' texts are about our account: quota, billing, key.
                $failureCode === 'provider_busy' ? $this->providerMessage($result) : null,
            ));

            return true;
        });
    }

    /** A queued generation that can never fit the model's limits fails at once, with no call. */
    private function failQueued(string $generationId): void
    {
        DB::transaction(function () use ($generationId): void {
            [, , $generation] = $this->lifecycle->lock($generationId) ?? [null, null, null];

            if ($generation === null || $generation->status !== GenerationStatus::Queued) {
                return;
            }

            $this->reservations->release($generation);
            $this->lifecycle->end($generation, GenerationStatus::Failed, ['failure_code' => 'too_large']);
            $this->events->append($generation, StreamEventType::Error, GenerationEvents::errorPayload('too_large'));
        });

        Log::warning('Generation failed: too_large', ['generation_id' => $generationId]);
    }

    /**
     * Fair order (HLD C5, D-027 Q7 reduced by D-028): oldest `queued_at` first, then id. Each model
     * has its own line (D-069), so waiting for one that is cooling down never holds up the others.
     */
    private function hasOlderQueued(Generation $generation, AiProviderModel $model): bool
    {
        return Generation::query()
            ->where('status', GenerationStatus::Queued->value)
            ->whereKeyNot($generation->id)
            ->where('provider_model_id', $model->id)
            ->where(fn ($query) => $query
                ->where('queued_at', '<', $generation->queued_at)
                ->orWhere(fn ($same) => $same->where('queued_at', $generation->queued_at)->where('id', '<', $generation->id)))
            ->exists();
    }
}
