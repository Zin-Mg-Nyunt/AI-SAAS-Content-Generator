<?php

namespace Database\Seeders;

use App\Domain\Providers\Models\AiProvider;
use App\Domain\Providers\Models\AiProviderModel;
use App\Domain\Providers\ProviderHealthService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * The launch provider and every model in `config('ai.gemini.models')`, switched on with the limits
 * written there (D-075). The key comes from `GEMINI_API_KEY` and is stored encrypted; without it
 * no model is offered to users until the admin adds one. Safe to run again: it adds what is
 * missing and finishes a model that never got limits, and never overwrites what the admin set.
 */
class AiProviderSeeder extends Seeder
{
    public function run(ProviderHealthService $health): void
    {
        $provider = AiProvider::query()->where('driver', 'gemini')->orderBy('id')->first()
            ?? new AiProvider(['driver' => 'gemini', 'label' => 'Google Gemini', 'priority' => 1]);

        // A provider without a key was never set up, so switching it on undoes no admin choice.
        if (($provider->credentials['api_key'] ?? '') === '') {
            $key = (string) config('ai.gemini.api_key');

            if ($key !== '') {
                $provider->credentials = ['api_key' => $key];
            }

            $provider->is_enabled = true;
        }

        $provider->save();

        $priority = 0;

        foreach ((array) config('ai.gemini.models') as $modelId => $settings) {
            $priority++;

            /** @var AiProviderModel $model */
            $model = $provider->models()->firstOrNew(['model_id' => $modelId]);

            if ($model->exists && ($model->rpm_limit !== null || $model->tpm_limit !== null || $model->rpd_limit !== null)) {
                continue;
            }

            $limits = [
                'rpm_limit' => $settings['RPM'] ?? null,
                'tpm_limit' => $settings['TPM'] ?? null,
                'rpd_limit' => $settings['RPD'] ?? null,
            ];

            $model->fill([
                'label' => $model->label ?? Str::headline($modelId),
                'priority' => $priority,
                'max_concurrency' => $settings['max_concurrency'] ?? 1,
                'languages' => $settings['languages'] ?? ['en'],
                // A model without all three limits can't run, so it stays off (D-070).
                'is_enabled' => ! in_array(null, $limits, true),
                ...$limits,
            ])->save();

            if ($model->is_enabled) {
                $health->enable($model);
            }
        }
    }
}
