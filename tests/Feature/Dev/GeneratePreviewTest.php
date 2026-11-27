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
            ->where('activeGeneration', null)
            ->where('lastCompleted', null)
            ->where('lastDidNotComplete', false));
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

it('hands an active generation to the page to resume', function (string $state, string $status) {
    $this->get("/dev/ui/generate?state={$state}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('activeGeneration.status', $status)
            ->where('credits.available', 36));
})->with([['queued', 'queued'], ['streaming', 'streaming']]);

it('shows the latest completed result but never an incomplete or failed one', function () {
    $this->get('/dev/ui/generate?state=completed')
        ->assertInertia(fn (Assert $page) => $page
            ->has('lastCompleted.content_html')
            ->where('lastDidNotComplete', false));

    $this->get('/dev/ui/generate?state=did-not-complete')
        ->assertInertia(fn (Assert $page) => $page
            ->where('lastCompleted', null)
            ->where('lastDidNotComplete', true));
});

it('maps the generate preview to the real /generate path', function () {
    $this->get('/dev/ui/generate')
        ->assertInertia(fn (Assert $page) => $page->where('preview.routes./generate', '/dev/ui/generate'));
});
