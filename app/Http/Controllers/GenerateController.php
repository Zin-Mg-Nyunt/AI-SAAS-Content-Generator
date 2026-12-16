<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\LandingCatalog;
use App\Domain\Generation\GenerationOptions;
use App\Domain\Generation\GenerationPageData;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Generate Content (HLD A6 U2): `/generate`, optionally `?template=slug`. */
class GenerateController extends Controller
{
    public function __invoke(Request $request, LandingCatalog $catalog, GenerationPageData $generations, GenerationOptions $options): Response
    {
        /** @var User $user */
        $user = $request->user();
        ['categories' => $categories, 'templates' => $templates] = $catalog->catalog();

        return Inertia::render('user/Generate', [
            'categories' => $categories,
            'options' => fn (): array => $options->for($user),
            'selectedTemplateId' => array_column($templates, 'id', 'slug')[(string) $request->string('template')] ?? null,
            ...$generations->output($user),
        ]);
    }
}
