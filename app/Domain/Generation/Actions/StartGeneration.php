<?php

namespace App\Domain\Generation\Actions;

use App\Domain\Admin\SettingsRepository;
use App\Domain\Billing\ReservationService;
use App\Domain\Catalog\Models\CustomTone;
use App\Domain\Catalog\Models\SystemTone;
use App\Domain\Catalog\Models\Template;
use App\Domain\Generation\Data\StartGenerationInput;
use App\Domain\Generation\Data\StartGenerationResult;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Enums\ToneType;
use App\Domain\Generation\Exceptions\GenerationRejected;
use App\Domain\Generation\Jobs\ProcessGeneration;
use App\Domain\Generation\ModelChoices;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\OutputLengths;
use App\Domain\Identity\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Accepts one generation request (HLD B2.1 steps 1-5, B3.1, C5; D-028):
 * 1. Maintenance blocks ordinary users' new requests (G-35, G-37).
 * 2. A repeated `client_request_id` returns the existing generation (idempotency).
 * 3. One transaction: lock user -> wallet; refuse a suspended account, an active generation
 *    (409 `generation_active`) or too few available credits (402) before any credit moves; insert
 *    the generation (queued, snapshot, active_user_id) and its reservation; dispatch the job (in the
 *    same transaction on the database queue, D-048). The unique indexes on active_user_id and (user_id, client_request_id) back up the lock.
 * The chosen AI model is checked first (D-069); it is fixed for the request and never swapped.
 * Template, tone and output length are copied into the snapshot here, so later edits never change the request.
 */
class StartGeneration
{
    public function __construct(
        private ReservationService $reservations,
        private SettingsRepository $settings,
        private ModelChoices $models,
    ) {}

    /**
     * @throws GenerationRejected
     * @throws ValidationException
     */
    public function handle(User $user, StartGenerationInput $input): StartGenerationResult
    {
        $maintenance = $this->settings->group('maintenance');

        if (filter_var($maintenance['enabled'], FILTER_VALIDATE_BOOL) && ! $user->isSuperAdmin()) {
            throw GenerationRejected::maintenance((string) $maintenance['message']);
        }

        $existing = $this->findByRequestId($user, $input->clientRequestId);

        if ($existing !== null) {
            return new StartGenerationResult($existing, created: false);
        }

        $this->models->assertUsable($input->modelId, $input->language);

        $cost = (int) $this->settings->group('credits')['generation_cost'];
        $snapshot = $this->snapshot($user, $input, $cost);

        try {
            return DB::transaction(function () use ($user, $input, $cost, $snapshot): StartGenerationResult {
                [$lockedUser, $wallet] = $this->reservations->lockWallet($user);

                if ($lockedUser->status === UserStatus::Deleted || $lockedUser->isSuspended()) {
                    throw GenerationRejected::accountUnavailable($lockedUser->suspensionMessage());
                }

                $existing = $this->findByRequestId($user, $input->clientRequestId);

                if ($existing !== null) {
                    return new StartGenerationResult($existing, created: false);
                }

                $active = Generation::query()->where('active_user_id', $user->getKey())->first();

                if ($active !== null) {
                    throw GenerationRejected::active($active);
                }

                if ($wallet->balance - $wallet->reserved < $cost) {
                    throw GenerationRejected::insufficientCredits();
                }

                $generation = Generation::query()->create([
                    'user_id' => $user->getKey(),
                    'template_id' => $input->templateId,
                    'tone_type' => $input->toneType,
                    'tone_id' => $input->toneId,
                    'language' => $input->language,
                    'provider_model_id' => $input->modelId,
                    'prompt' => $input->prompt,
                    'snapshot' => $snapshot,
                    'status' => GenerationStatus::Queued,
                    'active_user_id' => $user->getKey(),
                    'client_request_id' => $input->clientRequestId,
                    'queued_at' => now(),
                ]);

                $this->reservations->reserve($wallet, $generation, $cost);

                $this->dispatchJob($generation->id);

                return new StartGenerationResult($generation, created: true);
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Only reachable if some path skipped the user lock (HLD C2 "why both").
            $existing = $this->findByRequestId($user, $input->clientRequestId);

            if ($existing !== null) {
                return new StartGenerationResult($existing, created: false);
            }

            $active = Generation::query()->where('active_user_id', $user->getKey())->first();

            throw $active !== null ? GenerationRejected::active($active) : $exception;
        }
    }

    /**
     * With the database queue on this database connection the job row is inserted inside the
     * transaction, so a queued generation never exists without its job (a lost job would hold up
     * the fair queue until Queue Wait Expiry, D-048). Any other queue gets the job after commit,
     * so a sync or remote queue never runs or sees it before the generation is committed.
     */
    private function dispatchJob(string $generationId): void
    {
        $queue = (string) config('queue.default');
        $driver = config("queue.connections.{$queue}.driver");
        $queueConnection = config("queue.connections.{$queue}.connection") ?? config('database.default');

        if ($driver === 'database' && $queueConnection === DB::connection()->getName()) {
            ProcessGeneration::dispatch($generationId)->beforeCommit();

            return;
        }

        ProcessGeneration::dispatch($generationId)->afterCommit();
    }

    private function findByRequestId(User $user, string $clientRequestId): ?Generation
    {
        return Generation::query()
            ->where('user_id', $user->getKey())
            ->where('client_request_id', $clientRequestId)
            ->first();
    }

    /**
     * What the prompt and the history need, frozen at request time (HLD B2.1 step 5, C2). Holds the
     * template's system prompt and the tone sample, so it is never sent to the browser.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function snapshot(User $user, StartGenerationInput $input, int $cost): array
    {
        $template = Template::query()
            ->whereKey($input->templateId)
            ->where('is_active', true)
            ->whereHas('category', fn ($query) => $query->where('is_active', true))
            ->first();

        if ($template === null) {
            throw ValidationException::withMessages(['template_id' => 'This template is no longer available.']);
        }

        $amount = OutputLengths::amount($input->outputLength, $template->slug, $template->category->slug);

        if ($amount === null) {
            throw ValidationException::withMessages(['output_length' => 'This template does not offer this length. Choose another one.']);
        }

        $tone = $input->toneType === ToneType::System
            ? SystemTone::query()->whereKey($input->toneId)->where('is_active', true)->first()
            : CustomTone::query()->whereKey($input->toneId)->where('user_id', $user->getKey())->first();

        if ($tone === null) {
            throw ValidationException::withMessages(['tone_id' => 'This tone is no longer available.']);
        }

        $toneSnapshot = $tone instanceof SystemTone
            ? [
                'type' => ToneType::System->value,
                'id' => $tone->id,
                'name' => $tone->name,
                'style_instructions' => $tone->style_instructions,
                'sample_content' => $tone->sample_content,
            ]
            : [
                'type' => ToneType::Custom->value,
                'id' => $tone->id,
                'name' => $tone->name,
                'description' => $tone->description,
                'sample_content' => $tone->sample_content,
            ];

        return [
            'template' => [
                'id' => $template->id,
                'name' => $template->name,
                'slug' => $template->slug,
                'icon' => $template->icon,
                'system_prompt' => $template->system_prompt,
                'category' => $template->category->name,
            ],
            'tone' => $toneSnapshot,
            'output_length' => ['value' => $input->outputLength->value, 'amount' => $amount],
            'cost' => $cost,
        ];
    }
}
