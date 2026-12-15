<?php

namespace App\Http\Controllers;

use App\Domain\Admin\SettingsRepository;
use App\Domain\Catalog\LandingCatalog;
use App\Domain\Catalog\Models\SystemTone;
use App\Domain\Catalog\UserToneCache;
use App\Domain\Generation\GenerationPageData;
use App\Domain\Generation\ModelChoices;
use App\Domain\Generation\OutputLengths;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Generate Content (HLD A6 U2): `/generate`, optionally `?template=slug`. */
class GenerateController extends Controller
{
    public function __invoke(Request $request, LandingCatalog $catalog, UserToneCache $tones, SettingsRepository $settings, GenerationPageData $generations, ModelChoices $models): Response
    {
        /** @var User $user */
        $user = $request->user();
        ['categories' => $categories, 'templates' => $templates] = $catalog->catalog();

        $categorySlugs = array_column($categories, 'slug', 'id');

        return Inertia::render('user/Generate', [
            'categories' => $categories,
            'options' => fn (): array => [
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
                    $tones->get($user),
                ),
                'models' => $models->options(),
                'generationCost' => (int) $settings->group('credits')['generation_cost'],
                'promptMaxLength' => (int) config('generation.prompt_max_length'),
            ],
            'selectedTemplateId' => array_column($templates, 'id', 'slug')[(string) $request->string('template')] ?? null,
            ...$generations->output($user),
        ]);
    }
}
