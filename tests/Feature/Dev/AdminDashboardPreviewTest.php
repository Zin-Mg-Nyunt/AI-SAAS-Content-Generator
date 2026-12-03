<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Admin Dashboard and Contact Messages previews (A8). Preview routes are never
 * registered while testing (D-012), so routes/dev.php is loaded explicitly.
 */
beforeEach(function () {
    $this->withoutVite();

    Route::middleware('web')->group(base_path('routes/dev.php'));
    Route::getRoutes()->refreshNameLookups();
});

it('renders the dashboard for the admin with the last 30 days by default', function () {
    $this->get('/dev/ui/admin')
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Dashboard')
            ->where('auth.user.role', 'admin')
            ->where('filters.range', '30d')
            ->where('usage.unit', 'day')
            ->has('usage.buckets', 30)
            ->has('stats.generations.completed')
            ->has('ops.health', 3)
            ->where('ops.health.0.is_active_model', true)
            ->has('ops.messages', 5)
            ->where('ops.new_messages', 3)
            ->where('payments', fn ($payments) => count($payments) <= 10));
});

it('buckets by hour for a single day and by day otherwise', function (string $query, string $unit) {
    $this->get("/dev/ui/admin?{$query}")
        ->assertInertia(fn (Assert $page) => $page->where('usage.unit', $unit));
})->with([
    ['range=today', 'hour'],
    ['range=7d', 'day'],
    ['range=custom&from=2026-11-05&to=2026-11-05', 'hour'],
    ['range=custom&from=2026-11-05&to=2026-11-09', 'day'],
]);

it('falls back to the default for an invalid range', function (string $query) {
    $this->get("/dev/ui/admin?{$query}")
        ->assertInertia(fn (Assert $page) => $page->where('filters.range', '30d'));
})->with(['range=forever', 'range=custom', 'range=custom&from=2026-11-09&to=2026-11-05']);

it('previews no recent traffic and a new installation', function () {
    $this->get('/dev/ui/admin?state=idle')
        ->assertInertia(fn (Assert $page) => $page
            ->where('ops.health.0.success_rate_last_hour', null)
            ->where('ops.active_generations', 0));

    $this->get('/dev/ui/admin?state=empty')
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.revenue_cents', 0)
            ->has('payments', 0)
            ->has('ops.messages', 0));
});

it('never sends prompts or generated text to the admin dashboard (G-9)', function () {
    $content = json_encode($this->get('/dev/ui/admin?range=year')->viewData('page')['props']);

    foreach (['"prompt"', '"content_html"', '"content_text"', '"snippet"', '"title"'] as $key) {
        expect($content)->not->toContain($key);
    }
});

it('lists messages 20 per page, newest first, with counts', function () {
    $this->get('/dev/ui/admin/messages')
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Messages')
            ->where('messages.per_page', 20)
            ->where('messages.total', 30)
            ->has('messages.data', 20)
            ->where('counts', ['all' => 30, 'new' => 3])
            ->where('openMessage', null));
});

it('filters by status and searches name, email or subject only', function () {
    $this->get('/dev/ui/admin/messages?status=new')
        ->assertInertia(fn (Assert $page) => $page->where('messages.total', 3));

    $this->get('/dev/ui/admin/messages?q=KBZPAY')
        ->assertInertia(fn (Assert $page) => $page->where('messages.total', 1));

    // "WavePay" appears only in a message body.
    $this->get('/dev/ui/admin/messages?q=WavePay')
        ->assertInertia(fn (Assert $page) => $page->where('messages.total', 0));
});

it('opens the message named in the query', function () {
    $this->get('/dev/ui/admin/messages?message=300')
        ->assertInertia(fn (Assert $page) => $page->where('openMessage.id', 300));
});

it('maps both admin previews to their real paths', function () {
    $this->get('/dev/ui/admin')
        ->assertInertia(fn (Assert $page) => $page
            ->where('preview.routes./admin', '/dev/ui/admin')
            ->where('preview.routes./admin/messages', '/dev/ui/admin/messages'));
});
