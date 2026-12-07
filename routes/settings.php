<?php

use App\Http\Controllers\Settings\GoogleAccountController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');

    // Google link management (D-041): one Google account at a time. The round trips are GET so the
    // password confirmation can return to them; Socialite's state check protects the callback.
    Route::get('settings/google/connect', [GoogleAccountController::class, 'connect'])
        ->middleware(RequirePassword::class)
        ->name('google.connect');
    Route::get('settings/google/reauthenticate', [GoogleAccountController::class, 'reauthenticate'])
        ->name('google.reauthenticate');
    Route::delete('settings/google', [GoogleAccountController::class, 'destroy'])
        ->middleware('throttle:6,1')
        ->name('google.unlink');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');
});
