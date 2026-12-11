<?php

namespace App\Console\Commands;

use App\Domain\Providers\Data\ProviderModelConfig;
use App\Domain\Providers\Models\AiProvider;
use App\Domain\Providers\Models\AiProviderModel;
use App\Domain\Providers\ProviderHealthService;
use App\Domain\Providers\ProviderRegistry;
use Database\Seeders\AiProviderSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Enters the Gemini key and limits until the admin AI Providers screen exists (phases 10-11). The
 * key is read with hidden input, never as an option (shell history), and is stored encrypted. The
 * limits have no defaults: they must be the ones AI Studio shows for the model (D-045).
 */
#[Signature('app:setup-provider')]
#[Description('Enter the Gemini API key and rate limits, and turn generation on')]
class SetupProvider extends Command
{
    public function handle(ProviderHealthService $health, ProviderRegistry $registry): int
    {
        if (! AiProvider::query()->exists()) {
            $this->callSilent('db:seed', ['--class' => AiProviderSeeder::class, '--force' => true]);
        }

        $provider = AiProvider::query()->where('driver', 'gemini')->first();
        $model = $provider?->models()->where('model_id', config('ai.gemini.default_model'))->first();

        if ($provider === null || $model === null) {
            $this->components->error('No Gemini provider with the model '.config('ai.gemini.default_model').' was found.');

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('Model', $model->model_id);

        $hasKey = ($provider->credentials['api_key'] ?? '') !== '';
        $key = trim((string) $this->secret($hasKey ? 'Gemini API key (leave empty to keep the saved one)' : 'Gemini API key'));

        if ($key === '' && ! $hasKey) {
            $this->components->error('An API key is required.');

            return self::FAILURE;
        }

        $limits = [];

        foreach (['rpm_limit' => 'Requests per minute (RPM)', 'tpm_limit' => 'Tokens per minute (TPM)', 'rpd_limit' => 'Requests per day (RPD)'] as $column => $label) {
            $answer = str_replace([',', '_', ' '], '', (string) $this->ask("{$label}, from AI Studio", $model->{$column} === null ? null : (string) $model->{$column}));

            if (preg_match('/^[1-9]\d{0,8}$/D', $answer) !== 1) {
                $this->components->error("{$label} must be a whole number above 0. Nothing was saved.");

                return self::FAILURE;
            }

            $limits[$column] = (int) $answer;
        }

        DB::transaction(function () use ($provider, $model, $key, $limits): void {
            $provider->update(['is_enabled' => true, ...($key === '' ? [] : ['credentials' => ['api_key' => $key]])]);
            // At most one model may be active (unique index), so the others go first.
            AiProviderModel::query()->whereKeyNot($model->id)->update(['is_active_for_generation' => false]);
            $model->update([...$limits, 'is_enabled' => true, 'is_active_for_generation' => true]);
        });
        $health->enable($model);

        $this->components->info('Saved. Generation is on.');

        if (! $this->confirm('Test the connection now? This sends one small request to Gemini.', true)) {
            return self::SUCCESS;
        }

        $result = $registry->driver($provider->driver)->testConnection(ProviderModelConfig::fromModel($model->fresh(['provider']) ?? $model));

        if (! $result->ok) {
            $this->components->error('The test failed: '.($result->errorClass->value ?? 'unknown error').($result->httpStatus === null ? '' : " (HTTP {$result->httpStatus})").'. Check the key and run this command again.');

            return self::FAILURE;
        }

        $this->components->info("Gemini answered in {$result->latencyMs} ms.");

        return self::SUCCESS;
    }
}
