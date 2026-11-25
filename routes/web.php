<?php

use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

/*
 * Local-only UI preview of the shared components and the admin shell (step 0.4).
 * Not registered in any other environment; remove in Phase 12.
 */
if (app()->isLocal()) {
    Route::middleware('auth')->prefix('dev/ui')->group(function () {
        Route::inertia('/', 'dev/UiPreview')->name('dev.ui');
        Route::inertia('admin', 'admin/dev/UiPreview')->name('dev.ui.admin');
    });
}

require __DIR__.'/settings.php';
