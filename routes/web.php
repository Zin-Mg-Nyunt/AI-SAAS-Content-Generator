<?php

use App\Http\Controllers\Auth\GoogleLoginController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

// Google sign-in (HLD B1.2). The callback also ends the signed-in Settings round trips (D-041).
Route::prefix('auth/google')->name('auth.google.')->controller(GoogleLoginController::class)->group(function () {
    Route::get('redirect', 'redirect')->middleware('guest')->name('redirect');
    Route::get('callback', 'callback')->middleware('throttle:google')->name('callback');
});

// An unverified user can open the dashboard and sees the verify banner (HLD B1.1);
// generate and checkout routes will add `verified`.
Route::middleware(['auth'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
