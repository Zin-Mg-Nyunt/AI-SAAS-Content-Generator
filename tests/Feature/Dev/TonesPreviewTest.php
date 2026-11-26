<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * My Tones preview (A4). Preview routes are never registered while testing
 * (D-012), so routes/dev.php is loaded explicitly.
 */
beforeEach(function () {
    $this->withoutVite();

    Route::middleware('web')->group(base_path('routes/dev.php'));
    Route::getRoutes()->refreshNameLookups();
});

it('renders system tones, the user tones and the limits', function () {
    $this->get('/dev/ui/tones?as=user')
        ->assertInertia(fn (Assert $page) => $page
            ->component('user/Tones')
            ->has('systemTones', 5)
            ->has('customTones', 3)
            ->has('customTones.0', fn (Assert $tone) => $tone
                ->hasAll(['id', 'name', 'description', 'sample_content', 'updated_at']))
            ->where('limits.maxTones', 20)
            ->where('limits.nameMax', 60)
            ->where('limits.sampleMin', 50)
            ->where('limits.sampleMax', 3000)
            ->where('limits.descriptionMax', 300));
});

it('never sends system tone style instructions to users', function () {
    $this->get('/dev/ui/tones')
        ->assertInertia(fn (Assert $page) => $page
            ->has('systemTones.0', fn (Assert $tone) => $tone
                ->missing('style_instructions')
                ->etc()));
});

it('previews the empty and full tone lists', function (string $state, int $count) {
    $this->get("/dev/ui/tones?state={$state}")
        ->assertInertia(fn (Assert $page) => $page->has('customTones', $count));
})->with([['empty', 0], ['limit', 20]]);

it('maps the tones preview to the real /tones path', function () {
    $this->get('/dev/ui/tones')
        ->assertInertia(fn (Assert $page) => $page->where('preview.routes./tones', '/dev/ui/tones'));
});
