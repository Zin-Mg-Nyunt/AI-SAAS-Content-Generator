<?php

use App\Dev\Http\PreviewPersona;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The preview routes are never registered in the testing environment (D-012),
 * so these tests load routes/dev.php explicitly to check the persona switch.
 */
beforeEach(function () {
    // Preview pages are left out of production builds (D-015), so these tests
    // check props without loading assets from the Vite manifest.
    $this->withoutVite();

    Route::middleware('web')->group(base_path('routes/dev.php'));
    Route::getRoutes()->refreshNameLookups();
});

it('shares the default user persona with mock credits', function () {
    $this->get('/dev/ui')
        ->assertInertia(fn (Assert $page) => $page
            ->component('dev/Index')
            ->where('auth.user.name', 'Thiri Aung')
            ->where('auth.user.role', 'user')
            ->where('credits.available', 37)
            ->where('preview.persona', 'user')
            ->where('preview.maintenance', false));
});

it('switches persona and maintenance from the query string and remembers them', function () {
    $this->get('/dev/ui?as=admin&maintenance=1')
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.role', 'admin')
            ->where('preview.maintenance', true));

    $this->get('/dev/ui/admin/components')
        ->assertInertia(fn (Assert $page) => $page
            ->component('dev/admin/Components')
            ->where('preview.persona', 'admin')
            ->where('preview.maintenance', true));
});

it('shares no signed-in user for the guest persona', function () {
    $this->get('/dev/ui?as=guest')
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user', null)
            ->where('credits', null));
});

it('ignores an unknown persona and keeps the default', function () {
    $this->get('/dev/ui?as=superuser')
        ->assertInertia(fn (Assert $page) => $page->where('preview.persona', 'user'));
});

it('shares the preview route map for registered screens only', function () {
    Route::middleware(['web', PreviewPersona::class])->prefix('dev/ui')->name('dev.ui.')->group(function () {
        Route::inertia('landing', 'dev/Index')->name('screen.landing');
        Route::inertia('generate', 'dev/Index')->name('screen.generate');
        Route::inertia('content/{id}', 'dev/Index')->name('screen.content.show');
    });
    Route::getRoutes()->refreshNameLookups();

    $this->get('/dev/ui')
        ->assertInertia(fn (Assert $page) => $page
            ->where('preview.routes./', '/dev/ui/landing')
            ->where('preview.routes./generate', '/dev/ui/generate')
            ->where('preview.routes./content/{id}', '/dev/ui/content/{id}'));
});

it('leaves the index and preview tools out of the route map', function () {
    $this->get('/dev/ui')
        ->assertInertia(fn (Assert $page) => $page->where(
            'preview.routes',
            fn ($routes) => collect($routes)->doesntContain(
                fn (string $previewPath) => in_array($previewPath, ['/dev/ui', '/dev/ui/components', '/dev/ui/admin/components'], true),
            ),
        ));
});
