<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Admin Users and User Detail previews (A9). Preview routes are never
 * registered while testing (D-012), so routes/dev.php is loaded explicitly.
 */
beforeEach(function () {
    $this->withoutVite();

    Route::middleware('web')->group(base_path('routes/dev.php'));
    Route::getRoutes()->refreshNameLookups();
});

it('lists users twenty per page for the admin', function () {
    $this->get('/dev/ui/admin/users')
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Users')
            ->where('auth.user.role', 'admin')
            ->has('users.data', 20)
            ->where('total', 30));
});

it('filters by status and searches name or email', function () {
    $this->get('/dev/ui/admin/users?status=suspended')
        ->assertInertia(fn (Assert $page) => $page->has('users.data', 2));

    $this->get('/dev/ui/admin/users?q=SHWECAFE')
        ->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.id', 102));

    $this->get('/dev/ui/admin/users?state=empty')
        ->assertInertia(fn (Assert $page) => $page->has('users.data', 0));
});

it('shows a suspended user with one current suspension', function () {
    $this->get('/dev/ui/admin/users/102')
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/UserDetail')
            ->where('filters.tab', 'overview')
            ->where('user.status', 'suspended')
            ->where('user.suspensions', fn ($rows) => collect($rows)->whereNull('ended_at')->count() === 1));
});

it('pages and filters the content history and transactions', function () {
    $this->get('/dev/ui/admin/users/102?tab=content')
        ->assertInertia(fn (Assert $page) => $page
            ->has('generations.data', 20)
            ->where('generations.total', 27));

    $this->get('/dev/ui/admin/users/102?tab=content&status=failed')
        ->assertInertia(fn (Assert $page) => $page
            ->where('generations.data', fn ($rows) => collect($rows)->every(fn ($row) => $row['status'] === 'failed')));

    $this->get('/dev/ui/admin/users/102?tab=credits&type=purchase')
        ->assertInertia(fn (Assert $page) => $page->has('transactions.data', 2));
});

it('never sends prompts, titles or generated text to admins (G-9)', function (string $url) {
    $props = $this->get($url)->viewData('page')['props'];
    $keys = [];
    array_walk_recursive($props, function ($value, $key) use (&$keys) {
        $keys[] = $key;
    });

    expect(array_intersect($keys, ['prompt', 'title', 'topic', 'content', 'output', 'body', 'sample_content', 'content_title']))->toBe([]);
})->with(['/dev/ui/admin/users', '/dev/ui/admin/users/101?tab=content', '/dev/ui/admin/users/102?tab=credits']);

it('returns 404 for an unknown user', function () {
    $this->get('/dev/ui/admin/users/999999')->assertNotFound();
});
