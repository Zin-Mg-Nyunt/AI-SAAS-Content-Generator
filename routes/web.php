<?php

use App\Http\Controllers\Auth\AuthPageController;
use App\Http\Controllers\Auth\GoogleLoginController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\ContactMessageController;
use App\Http\Controllers\ContentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GenerateController;
use App\Http\Controllers\GenerationController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\SeoController;
use Illuminate\Support\Facades\Route;

// Landing page (HLD A4): open to guests and signed-in visitors.
Route::get('/', LandingController::class)->name('home');

// Contact form (HLD B5.6): open to guests; 3 per 10 minutes per IP.
Route::post('contact', [ContactMessageController::class, 'store'])->middleware('throttle:contact')->name('contact.store');

Route::get('sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');
Route::get('robots.txt', [SeoController::class, 'robots'])->name('seo.robots');

// The one public sign-in page (HLD A5): login, register, forgot, reset, Google link, 2FA, expired link.
Route::get('auth', AuthPageController::class)->name('auth');

// Google sign-in (HLD B1.2). The callback also ends the signed-in Settings round trips (D-041).
Route::prefix('auth/google')->name('auth.google.')->controller(GoogleLoginController::class)->group(function () {
    Route::get('redirect', 'redirect')->middleware('guest')->name('redirect');
    Route::get('callback', 'callback')->middleware('throttle:google')->name('callback');
});

// An unverified user can open the dashboard and sees the verify banner (HLD B1.1);
// starting a generation or a checkout needs `verified`.
Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    // The page opens for an unverified user; starting a generation needs `verified` (HLD A2).
    Route::get('generate', GenerateController::class)->name('generate');
});

// Generation endpoints (HLD A3, B2.1). Only starting a generation counts against the 6/min limit (C5).
Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('generations', [GenerationController::class, 'store'])->middleware(['maintenance-readonly', 'throttle:generate'])->name('generations.store');
});

// Balance, packages and history (HLD A6 U5); buying needs `verified`.
Route::get('billing', BillingController::class)->middleware('auth')->name('billing');

// Starts a Stripe Checkout purchase (HLD A3, B3.2); credits are added only once Stripe confirms the payment (D-063).
Route::post('billing/checkout', CheckoutController::class)->middleware(['auth', 'verified', 'maintenance-readonly:purchases', 'throttle:checkout'])->name('billing.checkout');

// Following a generation: owner only, shared tracking limit (HLD C6.5, D-026).
Route::middleware(['auth', 'throttle:generation-tracking'])->prefix('generations/{generation}')->name('generations.')->controller(GenerationController::class)->group(function () {
    Route::get('status', 'status')->name('status');
    Route::get('stream', 'stream')->middleware('throttle:generation-stream')->name('stream');
    Route::post('cancel', 'cancel')->name('cancel');
    Route::post('acknowledge', 'acknowledge')->name('acknowledge');
});

// Saved content (HLD A6 U3, B4): owner only; unverified users may use what they have (A2).
Route::middleware(['auth'])->prefix('content')->name('content.')->controller(ContentController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('{content}', 'show')->name('show');
    Route::patch('{content}', 'update')->middleware(['maintenance-readonly', 'throttle:content-save'])->name('update');
    Route::delete('{content}', 'destroy')->middleware('maintenance-readonly')->name('destroy');
    Route::get('{content}/export/txt', 'export')->name('export');
});

require __DIR__.'/settings.php';
require __DIR__.'/admin.php';
