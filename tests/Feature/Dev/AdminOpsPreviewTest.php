<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Admin Transactions, Activity Logs and AI Providers previews (A11). Preview
 * routes are never registered while testing (D-012).
 */
beforeEach(function () {
    $this->withoutVite();

    Route::middleware('web')->group(base_path('routes/dev.php'));
    Route::getRoutes()->refreshNameLookups();
});

it('filters the ledger and payments', function () {
    $this->get('/dev/ui/admin/transactions')
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Transactions')
            ->where('auth.user.role', 'admin')
            ->has('ledger.data', 20));

    $this->get('/dev/ui/admin/transactions?type=account_deletion_forfeit')
        ->assertInertia(fn (Assert $page) => $page->has('ledger.data', 1));

    $this->get('/dev/ui/admin/transactions?tab=payments&status=failed')
        ->assertInertia(fn (Assert $page) => $page->has('payments.data', 2));
});

it('filters activity logs and critical errors', function () {
    $this->get('/dev/ui/admin/activity-logs?target=user')
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/ActivityLogs')
            ->where('logs.data', fn ($logs) => collect($logs)->every(fn ($log) => $log['target_type'] === 'user')));

    $this->get('/dev/ui/admin/activity-logs?tab=errors&critical=1')
        ->assertInertia(fn (Assert $page) => $page->has('errors.data', 2));
});

it('sends only a masked key hint and no provider secret', function () {
    $props = $this->get('/dev/ui/admin/providers?tab=configuration')->viewData('page')['props'];
    $provider = $props['providers'][0];

    expect($provider)->not->toHaveKey('api_key')
        ->and($provider['api_key_hint'])->toContain('…')
        ->and(json_encode($props))->not->toMatch('/AIza[0-9A-Za-z_-]{20,}/');
});

it('serves each monitoring range', function (string $query, string $unit, int $count) {
    $this->get('/dev/ui/admin/providers?tab=monitoring&'.$query)
        ->assertInertia(fn (Assert $page) => $page
            ->where('monitoring.unit', $unit)
            ->has('monitoring.buckets', $count));
})->with([
    ['range=1h', 'minute', 12],
    ['range=24h', 'hour', 24],
    ['range=7d', 'day', 7],
    ['range=30d', 'day', 30],
    ['range=30d&per=week', 'week', 5],
]);

it('never sends prompts or generated text to admins (G-9)', function (string $url) {
    $props = $this->get($url)->viewData('page')['props'];
    $keys = [];
    array_walk_recursive($props, function ($value, $key) use (&$keys) {
        $keys[] = $key;
    });

    expect(array_intersect($keys, ['prompt', 'title', 'topic', 'content', 'output', 'body']))->toBe([]);
})->with(['/dev/ui/admin/transactions', '/dev/ui/admin/activity-logs', '/dev/ui/admin/providers?tab=monitoring']);
