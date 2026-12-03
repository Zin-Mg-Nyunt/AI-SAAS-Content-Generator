<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Credit & Billing preview (A7). Preview routes are never registered while
 * testing (D-012), so routes/dev.php is loaded explicitly. Nothing talks to
 * Stripe (D-017).
 */
beforeEach(function () {
    $this->withoutVite();

    Route::middleware('web')->group(base_path('routes/dev.php'));
    Route::getRoutes()->refreshNameLookups();
});

it('renders the balance, packages and a paged unified history', function () {
    $this->get('/dev/ui/billing?as=user')
        ->assertInertia(fn (Assert $page) => $page
            ->component('user/Billing')
            ->where('balance', ['balance' => 37, 'reserved' => 0, 'available' => 37])
            ->where('totalPurchased', 50)
            ->has('packages', 3)
            ->where('selectedPackageId', null)
            ->where('transactions.per_page', 20)
            ->where('transactions.total', 41)
            ->has('transactions.data', 20)
            ->where('transactions.data.0.balance_after', null)
            ->where('transactions.data.0.payment_status', 'pending')
            ->where('transactions.data.1.balance_after', 37)
            ->where('filters', ['type' => null, 'from' => null, 'to' => null])
            ->where('checkout', null)
            ->where('credits.available', 37));
});

it('highlights the package from ?package= when it is active', function () {
    $this->get('/dev/ui/billing?package=3')
        ->assertInertia(fn (Assert $page) => $page->where('selectedPackageId', 3));

    $this->get('/dev/ui/billing?package=99')
        ->assertInertia(fn (Assert $page) => $page->where('selectedPackageId', null));
});

it('filters by type, with confirmed-cancel charges counted as generations', function () {
    $this->get('/dev/ui/billing?type=generation')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.type', 'generation')
            ->where('transactions.total', 36)
            ->where('transactions.data', fn ($rows) => collect($rows)->every(
                fn (array $row) => in_array($row['type'], ['generation', 'generation_cancelled'], true)
            )));

    $this->get('/dev/ui/billing?type=purchase')
        ->assertInertia(fn (Assert $page) => $page->where('transactions.total', 3));

    $this->get('/dev/ui/billing?type=unknown')
        ->assertInertia(fn (Assert $page) => $page->where('filters.type', null));
});

it('shows deleted content as "Content deleted" without a link', function () {
    $this->get('/dev/ui/billing?type=generation&page=2')
        ->assertInertia(fn (Assert $page) => $page
            ->where('transactions.data', fn ($rows) => collect($rows)->contains(
                fn (array $row) => $row['content_deleted'] === true
                    && $row['content_id'] === null
                    && $row['description'] === 'Content deleted'
            )));
});

it('keeps a returned payment Pending first and never adds its credits yet', function () {
    $this->get('/dev/ui/billing?checkout=success&package=2&attempt=a1')
        ->assertInertia(fn (Assert $page) => $page
            ->where('checkout.status', 'pending')
            ->where('checkout.credits', 150)
            ->where('balance.available', 37)
            ->where('totalPurchased', 50)
            ->where('transactions.data.0.payment_status', 'pending')
            ->where('transactions.data.0.credits', 0));
});

it('confirms the payment once the mock webhook time has passed', function () {
    $this->get('/dev/ui/billing?checkout=success&package=2&attempt=a2');

    $this->travel(10)->seconds();

    $this->get('/dev/ui/billing?checkout=success&package=2&attempt=a2')
        ->assertInertia(fn (Assert $page) => $page
            ->where('checkout.status', 'paid')
            ->where('balance.available', 187)
            ->where('totalPurchased', 200)
            ->where('credits.available', 187)
            ->where('transactions.data.0.credits', 150)
            ->where('transactions.data.0.balance_after', 187));
});

it('previews the slow and cancelled returns', function () {
    $this->get('/dev/ui/billing?state=checkout-slow')
        ->assertInertia(fn (Assert $page) => $page
            ->where('checkout.status', 'pending')
            ->where('selectedPackageId', 2));

    $this->get('/dev/ui/billing?state=checkout-cancel')
        ->assertInertia(fn (Assert $page) => $page->where('checkout', ['status' => 'cancelled']));
});

it('shows an empty wallet and history for an unverified account', function () {
    $this->get('/dev/ui/billing?as=unverified')
        ->assertInertia(fn (Assert $page) => $page
            ->where('balance.available', 0)
            ->where('totalPurchased', 0)
            ->where('transactions.total', 0));
});

it('maps the billing preview to the real /billing path', function () {
    $this->get('/dev/ui/billing')
        ->assertInertia(fn (Assert $page) => $page->where('preview.routes./billing', '/dev/ui/billing'));
});
