<?php

namespace Database\Seeders;

use App\Domain\Providers\Models\AiProvider;
use Illuminate\Database\Seeder;

/**
 * The one launch provider and its one free-tier model (D-045): off, without a key, without
 * limits and not active for generation. The admin adds the key, types in the limits shown in
 * Google AI Studio and turns it on. Never overwrites what already exists.
 */
class AiProviderSeeder extends Seeder
{
    public function run(): void
    {
        if (AiProvider::query()->exists()) {
            return;
        }

        $provider = AiProvider::query()->create([
            'driver' => 'gemini',
            'label' => 'Google Gemini',
            'is_enabled' => false,
        ]);

        $provider->models()->create([
            'model_id' => (string) config('ai.gemini.default_model'),
            'label' => 'Gemini Flash-Lite',
            'is_enabled' => false,
            'is_active_for_generation' => false,
            'max_concurrency' => 2,
            'languages' => ['en', 'my'],
        ]);
    }
}
