<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Content History and Content Detail previews (A6). Preview routes are never
 * registered while testing (D-012), so routes/dev.php is loaded explicitly.
 */
beforeEach(function () {
    $this->withoutVite();

    Route::middleware('web')->group(base_path('routes/dev.php'));
    Route::getRoutes()->refreshNameLookups();
});

it('lists 20 items per page, newest first, with snippets but never the full text (D-050)', function () {
    $this->get('/dev/ui/content')
        ->assertInertia(fn (Assert $page) => $page
            ->component('user/ContentHistory')
            ->where('hasContent', true)
            ->where('contents.per_page', 20)
            ->where('contents.total', 26)
            ->has('contents.data', 20)
            ->where('contents.data.0.title', 'Cold brew launch post for Shwe Café')
            ->has('contents.data.0', fn (Assert $item) => $item
                ->hasAll(['id', 'title', 'template', 'tone', 'language', 'snippet', 'created_at', 'updated_at'])
                ->missingAll(['content_html', 'content_text']))
            ->where('filters', ['q' => null, 'template' => null, 'tone' => null, 'from' => null, 'to' => null])
            ->has('options.templates')
            ->has('options.tones'));
});

it('opens the second page with the remaining items', function () {
    $this->get('/dev/ui/content?page=2')
        ->assertInertia(fn (Assert $page) => $page
            ->where('contents.current_page', 2)
            ->has('contents.data', 6));
});

it('searches prompts and text case-insensitively', function () {
    $this->get('/dev/ui/content?q=MOHINGA')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.q', 'MOHINGA')
            ->has('contents.data', 1)
            ->where('contents.data.0.title', 'Weekend brunch special: mohinga bowl + iced coffee'));
});

it('combines template, tone and date filters', function () {
    $this->get('/dev/ui/content?template=instagram-caption&tone=custom:shwe-cafe-voice&from=2026-10-01&to=2026-10-31')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.template', 'instagram-caption')
            ->where('filters.from', '2026-10-01')
            ->has('contents.data', 8)
            ->where('contents.data', fn ($items) => collect($items)->every(
                fn (array $item) => $item['template']['name'] === 'Instagram Caption'
                    && $item['tone']['name'] === 'Shwe Café voice'
                    && str_starts_with($item['created_at'], '2026-10')
            )));
});

it('ignores malformed dates', function () {
    $this->get('/dev/ui/content?from=yesterday')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.from', null)
            ->where('contents.total', 26));
});

it('offers deleted templates and tones by their snapshot names', function () {
    $this->get('/dev/ui/content')
        ->assertInertia(fn (Assert $page) => $page
            ->where('options.templates', fn ($options) => collect($options)->contains(
                fn (array $option) => $option['label'] === 'Job Description' && $option['available'] === false
            ))
            ->where('options.tones', fn ($options) => collect($options)->contains(
                fn (array $option) => $option['label'] === 'Festive' && $option['available'] === false
            )));
});

it('previews the empty and no-results states', function () {
    $this->get('/dev/ui/content?state=empty')
        ->assertInertia(fn (Assert $page) => $page
            ->where('hasContent', false)
            ->has('contents.data', 0));

    $this->get('/dev/ui/content?state=no-results')
        ->assertInertia(fn (Assert $page) => $page
            ->where('hasContent', true)
            ->where('filters.q', 'eid sale')
            ->where('filters.template', 'promotional-email')
            ->has('contents.data', 0));
});

it('shows one item in the editor with its snapshots', function () {
    $this->get('/dev/ui/content/01JD000000000000000000MKGV')
        ->assertInertia(fn (Assert $page) => $page
            ->component('user/ContentDetail')
            ->where('content.title', 'What is a React component?')
            ->where('content.template.name', 'Blog Article Writer')
            ->where('content.updated_at', '2026-11-22T09:31:00Z')
            ->where('content.content_html', fn (string $html) => str_contains($html, '<h1>What is a React component?</h1>')));
});

it('returns 404 for an unknown content id', function () {
    $this->get('/dev/ui/content/01JDUNKNOWN')->assertNotFound();
});

it('maps both content previews to their real paths', function () {
    $this->get('/dev/ui/content')
        ->assertInertia(fn (Assert $page) => $page
            ->where('preview.routes./content', '/dev/ui/content')
            ->where('preview.routes./content/{id}', '/dev/ui/content/{id}'));
});
