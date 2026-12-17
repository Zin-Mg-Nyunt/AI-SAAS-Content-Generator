<?php

use App\Domain\Billing\Models\CreditPackage;
use App\Domain\Catalog\Models\CustomTone;
use App\Domain\Catalog\Models\SystemTone;
use App\Domain\Catalog\Models\Template;
use App\Domain\Catalog\Models\TemplateCategory;
use App\Domain\Content\Models\Content;
use App\Domain\Generation\Models\Generation;
use App\Domain\Providers\Models\AiProvider;
use App\Domain\Providers\Models\AiProviderModel;
use App\Domain\Support\Models\ContactMessage;
use App\Models\User;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

/*
 * Access rules over every route (HLD C9 "Backend feature": auth, verification, suspension and role
 * for every route). The routes are read from the router, so a new route is checked without changing
 * this file; a route open to guests must be named here on purpose.
 */

/** Routes a guest may use: public pages, guest-only sign-in steps, signed links and webhooks. */
const PUBLIC_ROUTES = [
    'home', 'auth', 'auth.google.redirect', 'auth.google.callback', 'contact.store', 'seo.robots', 'seo.sitemap',
    'login', 'login.store', 'register', 'register.store', 'password.request', 'password.email',
    'password.reset', 'password.update', 'two-factor.login', 'two-factor.login.store',
    'email-change.confirm', 'email-change.apply', 'stripe.webhook', 'storage.local', 'storage.local.upload',
];

/** Signed-in actions that need a verified email: they spend, buy or delete (HLD A2). */
const VERIFIED_ROUTES = ['generations.store', 'billing.checkout', 'profile.destroy'];

/** @return list<RoutingRoute> the application's routes; dev-only tool routes start with "_" */
function applicationRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->reject(fn (RoutingRoute $route) => str_starts_with($route->uri(), '_') || $route->uri() === 'up')
        ->values()
        ->all();
}

function routeMethod(RoutingRoute $route): string
{
    return collect($route->methods())->reject(fn (string $method) => $method === 'HEAD')->first();
}

/** The route's address, each parameter filled with a real record (the user's own where it has an owner). */
function routeAddress(RoutingRoute $route, User $owner): string
{
    $isAdmin = str_starts_with($route->uri(), 'admin');
    $records = [
        'user' => fn () => $owner->id,
        'content' => fn () => Content::factory()->for(Generation::factory()->for($owner)->ended(), 'generation')->create()->id,
        'generation' => fn () => Generation::factory()->for($owner)->ended()->create()->id,
        'tone' => fn () => $isAdmin ? SystemTone::factory()->create()->id : CustomTone::factory()->for($owner)->create()->id,
        'message' => fn () => ContactMessage::factory()->create()->id,
        'provider' => fn () => AiProvider::factory()->create()->id,
        'model' => fn () => AiProviderModel::factory()->create()->id,
        'template' => fn () => Template::factory()->create()->id,
        'category' => fn () => TemplateCategory::factory()->create()->id,
        'package' => fn () => CreditPackage::factory()->create()->id,
        'kind' => fn () => 'templates',
        'id' => fn () => Template::factory()->create()->id,
    ];

    return '/'.preg_replace_callback('/\{(\w+)\??\}/', fn (array $match) => (string) (isset($records[$match[1]]) ? $records[$match[1]]() : 1), $route->uri());
}

test('every route that is not public needs a signed-in user', function () {
    $routes = collect(applicationRoutes());

    expect($routes->map->getName()->filter()->intersect(PUBLIC_ROUTES)->values()->all())
        ->toEqualCanonicalizing(PUBLIC_ROUTES);

    foreach ($routes->reject(fn (RoutingRoute $route) => in_array($route->getName(), PUBLIC_ROUTES, true)) as $route) {
        $this->json(routeMethod($route), routeAddress($route, User::factory()->create()))
            ->assertUnauthorized();
    }
});

test('every admin route answers 403 to an ordinary user', function () {
    $user = User::factory()->create();
    $adminRoutes = collect(applicationRoutes())->filter(fn (RoutingRoute $route) => str_starts_with($route->uri(), 'admin')
        || str_starts_with((string) $route->getName(), 'settings.two-factor.'));

    expect($adminRoutes)->not->toBeEmpty();

    foreach ($adminRoutes as $route) {
        $response = $this->actingAs($user)->json(routeMethod($route), routeAddress($route, $user));

        expect($response->status())->toBe(403, routeMethod($route).' '.$route->uri());
    }
});

test('a suspended user is refused on every signed-in page', function () {
    $user = User::factory()->create(['suspended_permanently' => true]);
    $pages = collect(applicationRoutes())->filter(fn (RoutingRoute $route) => routeMethod($route) === 'GET'
        && ! in_array($route->getName(), PUBLIC_ROUTES, true)
        && ! str_starts_with($route->uri(), 'admin'));

    expect($pages)->not->toBeEmpty();

    foreach ($pages as $route) {
        $this->actingAs($user)->json('GET', routeAddress($route, $user))
            ->assertForbidden();
    }
});

test('an unverified user may look around but not spend, buy or delete', function () {
    $user = User::factory()->unverified()->create();

    foreach (VERIFIED_ROUTES as $name) {
        $route = Route::getRoutes()->getByName($name);

        $this->actingAs($user)->json(routeMethod($route), routeAddress($route, $user))
            ->assertForbidden();
    }

    foreach (['dashboard', 'generate', 'content.index', 'tones.index', 'billing', 'settings.edit'] as $name) {
        $this->actingAs($user)->get(route($name))->assertOk();
    }
});
