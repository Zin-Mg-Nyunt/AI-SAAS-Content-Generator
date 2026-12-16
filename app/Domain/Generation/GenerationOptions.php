<?php

namespace App\Domain\Generation;

use App\Domain\Admin\SettingsRepository;
use App\Domain\Catalog\LandingCatalog;
use App\Domain\Catalog\Models\SystemTone;
use App\Domain\Catalog\UserToneCache;
use App\Models\User;

/** What the generation form offers, on the Generate page and in Quick Generate (HLD A6 U1, U2). */
class GenerationOptions
{
    public function __construct(
        private LandingCatalog $catalog,
        private UserToneCache $tones,
        private SettingsRepository $settings,
        private ModelChoices $models,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $user): array
    {
        ['categories' => $categories, 'templates' => $templates] = $this->catalog->catalog();
        $categorySlugs = array_column($categories, 'slug', 'id');

        return [
            // Added here, not in the cached catalog, so a config change shows at once (D-071).
            'templates' => array_map(fn (array $template): array => [
                ...$template,
                'lengths' => OutputLengths::options($template['slug'], $categorySlugs[$template['category_id']] ?? ''),
            ], $templates),
            'systemTones' => SystemTone::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'description'])
                ->map(fn (SystemTone $tone): array => ['id' => $tone->id, 'name' => $tone->name, 'description' => $tone->description])
                ->all(),
            'customTones' => array_map(
                fn (array $tone): array => ['id' => $tone['id'], 'name' => $tone['name']],
                $this->tones->get($user),
            ),
            'models' => $this->models->options(),
            'generationCost' => (int) $this->settings->group('credits')['generation_cost'],
            'promptMaxLength' => (int) config('generation.prompt_max_length'),
        ];
    }
}
