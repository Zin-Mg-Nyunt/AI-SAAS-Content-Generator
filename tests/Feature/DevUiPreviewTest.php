<?php

use App\Dev\Http\PreviewPersona;
use App\Models\User;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

it('registers no preview routes outside the local preview environment', function () {
    $previewRoutes = collect(Route::getRoutes()->getRoutes())->filter(
        fn (RoutingRoute $route) => str_starts_with($route->uri(), 'dev/')
            || in_array(PreviewPersona::class, $route->gatherMiddleware(), true),
    );

    expect($previewRoutes->map->uri()->values()->all())->toBe([]);
});

it('returns 404 for preview urls to guests and signed-in users', function (string $url) {
    $this->get($url)->assertNotFound();

    $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
})->with([
    '/dev/ui',
    '/dev/ui/components',
    '/dev/ui/admin/components',
    '/dev/ui/generate',
]);
