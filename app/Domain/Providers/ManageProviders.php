<?php

namespace App\Domain\Providers;

use App\Domain\Admin\AdminAudit;
use App\Domain\Generation\Enums\AttemptOutcome;
use App\Domain\Generation\Enums\AttemptPurpose;
use App\Domain\Generation\Models\GenerationAttempt;
use App\Domain\Providers\Data\ProviderModelConfig;
use App\Domain\Providers\Data\TestResult;
use App\Domain\Providers\Exceptions\ProviderChangeRefused;
use App\Domain\Providers\Exceptions\ProviderNotConfigured;
use App\Domain\Providers\Models\AiProvider;
use App\Domain\Providers\Models\AiProviderModel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Admin → AI Providers changes (HLD A7 row 7, B5.5, C4): providers, models, the one active
 * generation model and Test Connection. Each change and its audit entry share one transaction;
 * the API key is encrypted by the model cast, never audited, never returned (C7.5).
 * Refusals are `ProviderChangeRefused` exceptions with a message the admin can read.
 */
class ManageProviders
{
    public function __construct(
        private AdminAudit $audit,
        private ProviderHealthService $health,
        private ProviderSlots $slots,
        private ProviderRegistry $registry,
    ) {}

    /**
     * @param  array{label: string, priority: int, is_enabled: bool}  $fields
     */
    public function saveProvider(User $admin, ?AiProvider $provider, array $fields, #[SensitiveParameter] ?string $apiKey): AiProvider
    {
        return DB::transaction(function () use ($admin, $provider, $fields, $apiKey): AiProvider {
            $creating = $provider === null;
            $provider = $creating ? new AiProvider(['driver' => $this->registry->names()[0]]) : AiProvider::query()->lockForUpdate()->findOrFail($provider->id);
            $before = $creating ? null : $this->snapshot($provider);

            $provider->fill($fields);

            if ($apiKey !== null && $apiKey !== '') {
                $provider->credentials = ['api_key' => $apiKey];
            }

            $provider->save();
            $this->audit->record(
                $admin,
                $creating ? 'provider.created' : 'provider.updated',
                'ai_provider',
                $provider->id,
                $before,
                [...$this->snapshot($provider), 'key_replaced' => $apiKey !== null && $apiKey !== ''],
            );

            return $provider;
        });
    }

    /**
     * @param  array{model_id: string, label: string, is_enabled: bool, max_concurrency: int, rpm_limit: ?int, tpm_limit: ?int, rpd_limit: ?int, first_token_timeout_s: int, languages: list<string>}  $fields
     */
    public function saveModel(User $admin, ?AiProviderModel $model, array $fields): AiProviderModel
    {
        $provider = $model !== null
            ? $model->provider
            : (AiProvider::query()->orderBy('priority')->orderBy('id')->first() ?? throw new ProviderChangeRefused('Add a provider before adding a model.'));

        if (! array_key_exists($fields['model_id'], (array) config("ai.{$provider->driver}.models", []))) {
            throw new ProviderChangeRefused('This model has no developer settings yet (max output tokens). Add it to config/ai.php first.');
        }

        return DB::transaction(function () use ($admin, $model, $provider, $fields): AiProviderModel {
            $creating = $model === null;
            $model = $creating ? $provider->models()->make() : AiProviderModel::query()->lockForUpdate()->findOrFail($model->id);
            $before = $creating ? null : $this->snapshotModel($model);
            $wasEnabled = ! $creating && $model->is_enabled;

            $model->fill($fields);
            $model->save();

            if ($creating || $wasEnabled !== $model->is_enabled) {
                $this->syncHealth($model, $model->is_enabled);
            }

            $this->audit->record($admin, $creating ? 'model.created' : 'model.updated', 'ai_provider_model', $model->id, $before, $this->snapshotModel($model));

            return $model;
        });
    }

    public function setProviderEnabled(User $admin, AiProvider $provider, bool $enabled): void
    {
        DB::transaction(function () use ($admin, $provider, $enabled): void {
            $locked = AiProvider::query()->lockForUpdate()->findOrFail($provider->id);

            if ($locked->is_enabled === $enabled) {
                return;
            }

            $locked->is_enabled = $enabled;
            $locked->save();
            $this->audit->record($admin, $enabled ? 'provider.enabled' : 'provider.disabled', 'ai_provider', $locked->id, ['is_enabled' => ! $enabled], ['is_enabled' => $enabled]);
        });
    }

    public function setModelEnabled(User $admin, AiProviderModel $model, bool $enabled): void
    {
        DB::transaction(function () use ($admin, $model, $enabled): void {
            $locked = AiProviderModel::query()->lockForUpdate()->findOrFail($model->id);

            if ($locked->is_enabled === $enabled) {
                return;
            }

            $locked->is_enabled = $enabled;
            $locked->save();
            $this->syncHealth($locked, $enabled);
            $this->audit->record($admin, $enabled ? 'model.enabled' : 'model.disabled', 'ai_provider_model', $locked->id, ['is_enabled' => ! $enabled], ['is_enabled' => $enabled]);
        });
    }

    /** Exactly one model is active for generation (HLD C2, G-30): the old one is cleared first. */
    public function setActiveModel(User $admin, AiProviderModel $model): void
    {
        DB::transaction(function () use ($admin, $model): void {
            $locked = AiProviderModel::query()->lockForUpdate()->findOrFail($model->id);

            if (! $locked->is_enabled) {
                throw new ProviderChangeRefused('Turn this model on before making it the active model.');
            }

            if ($locked->is_active_for_generation) {
                return;
            }

            $previous = AiProviderModel::query()->where('is_active_for_generation', true)->lockForUpdate()->first();
            $previous?->forceFill(['is_active_for_generation' => false])->save();
            $locked->forceFill(['is_active_for_generation' => true])->save();
            $this->audit->record(
                $admin,
                'model.activated',
                'ai_provider_model',
                $locked->id,
                ['active_model_id' => $previous?->id],
                ['active_model_id' => $locked->id],
            );
        });
    }

    /**
     * One tiny real request, stored as a test attempt and kept out of user metrics; the model's
     * health is not touched (HLD B5.5, C4.4). Uses the active model, else the first enabled one.
     */
    public function testConnection(User $admin, AiProvider $provider): TestResult
    {
        $model = $provider->models()->orderByDesc('is_active_for_generation')->orderByDesc('is_enabled')->orderBy('id')->first()
            ?? throw new ProviderChangeRefused('Add a model to this provider before testing it.');

        try {
            $config = ProviderModelConfig::fromModel($model->load('provider'));
        } catch (ProviderNotConfigured $e) {
            throw new ProviderChangeRefused($e->getMessage(), previous: $e);
        }

        $decision = $this->slots->acquire($model, ProviderSlots::PURPOSE_TEST, null, ProviderSlots::estimateTokens('This is a connection test.', 16));

        if (! $decision->granted) {
            throw new ProviderChangeRefused(match ($decision->reason) {
                'disabled' => 'Turn the provider and the model on before testing.',
                'busy' => 'The model is busy with another call. Try again in a moment.',
                default => 'The model is not ready for a call right now ('.($decision->reason ?? 'unknown').').',
            });
        }

        $started = now();

        try {
            $result = $this->registry->driver($provider->driver)->testConnection($config);
        } finally {
            if ($decision->leaseId !== null) {
                $this->slots->release($decision->leaseId);
            }
        }

        GenerationAttempt::query()->create([
            'generation_id' => null,
            'provider_model_id' => $model->id,
            'attempt_no' => 1,
            'purpose' => AttemptPurpose::Test,
            'started_at' => $started,
            'total_ms' => $result->latencyMs,
            'outcome' => $result->ok ? AttemptOutcome::Completed : AttemptOutcome::Failed,
            'error_class' => $result->errorClass,
            'http_status' => $result->httpStatus,
            'message' => $result->ok ? null : mb_substr((string) ($result->errorCode ?? $result->errorClass->value ?? 'failed'), 0, 200),
        ]);

        $this->audit->record($admin, 'provider.tested', 'ai_provider', $provider->id, null, [
            'model_id' => $model->model_id,
            'ok' => $result->ok,
            'error_class' => $result->errorClass?->value,
        ]);

        return $result;
    }

    /** Health follows the model's switch (HLD C4.4): off → Disabled, on → a fresh Healthy state. */
    private function syncHealth(AiProviderModel $model, bool $enabled): void
    {
        $enabled ? $this->health->enable($model) : $this->health->disable($model);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(AiProvider $provider): array
    {
        return [
            'label' => $provider->label,
            'priority' => $provider->priority,
            'is_enabled' => $provider->is_enabled,
            'has_key' => ($provider->credentials['api_key'] ?? '') !== '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotModel(AiProviderModel $model): array
    {
        return $model->only(['model_id', 'label', 'is_enabled', 'max_concurrency', 'rpm_limit', 'tpm_limit', 'rpd_limit', 'first_token_timeout_s', 'languages']);
    }
}
