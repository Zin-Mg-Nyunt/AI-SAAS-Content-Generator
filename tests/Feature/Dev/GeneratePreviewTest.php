<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Generate preview (A5). Preview routes are never registered while testing
 * (D-012), so routes/dev.php is loaded explicitly.
 */
beforeEach(function () {
    $this->withoutVite();

    Route::middleware('web')->group(base_path('routes/dev.php'));
    Route::getRoutes()->refreshNameLookups();
});

it('renders the template browser data and options', function () {
    $this->get('/dev/ui/generate?as=user')
        ->assertInertia(fn (Assert $page) => $page
            ->component('user/Generate')
            ->has('categories', 6)
            ->has('options.templates', 18)
            ->where('options.generationCost', 1)
            ->where('options.promptMaxLength', 2000)
            ->where('selectedTemplateId', null)
            ->where('outputOwner', null)
            ->where('ownerContent', null)
            ->where('generationTracking.active', null)
            ->where('generationTracking.notices', []));
});

it('never sends template system prompts', function () {
    $this->get('/dev/ui/generate')
        ->assertInertia(fn (Assert $page) => $page
            ->has('options.templates.0', fn (Assert $template) => $template->missing('system_prompt')->etc()));
});

it('preselects a template from its slug', function () {
    $this->get('/dev/ui/generate?template=instagram-caption')
        ->assertInertia(fn (Assert $page) => $page->whereNot('selectedTemplateId', null));
});

it('hands the active owner to the page to resume and tracks it', function (string $state, string $status) {
    $this->get("/dev/ui/generate?state={$state}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('outputOwner.status', $status)
            ->where('outputOwner.ended_at', null)
            ->where('generationTracking.active.status', $status)
            ->where('ownerContent', null)
            ->where('credits.available', 36));
})->with([
    ['queued', 'queued'],
    ['processing', 'processing'],
    ['streaming', 'streaming'],
    ['connection-lost', 'streaming'],
]);

it('shows a completed owner from Content History but never failed text', function () {
    $this->get('/dev/ui/generate?state=completed')
        ->assertInertia(fn (Assert $page) => $page
            ->where('outputOwner.status', 'completed')
            ->has('ownerContent.content_html')
            ->where('generationTracking.active', null));

    // A failed owner leaves the panel empty; its unseen outcome is a notice (toast once).
    $this->get('/dev/ui/generate?state=owner-failed')
        ->assertInertia(fn (Assert $page) => $page
            ->where('outputOwner.status', 'failed')
            ->where('ownerContent', null)
            ->has('generationTracking.notices', 1)
            ->where('generationTracking.notices.0.status', 'failed')
            ->where('generationTracking.notices.0.content_id', null));
});

it('maps the generate preview to the real /generate path', function () {
    $this->get('/dev/ui/generate')
        ->assertInertia(fn (Assert $page) => $page->where('preview.routes./generate', '/dev/ui/generate'));
});
