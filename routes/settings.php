<?php

use App\Http\Controllers\CustomToneController;
use App\Http\Controllers\Settings\AppearanceController;
use App\Http\Controllers\Settings\EmailChangeController;
use App\Http\Controllers\Settings\GoogleAccountController;
use App\Http\Controllers\Settings\PasswordSetupController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->middleware('maintenance-readonly')->name('profile.update');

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

    // Email change (HLD B1.3, D-044): unverified users may change it too (HLD A2). A request needs a
    // recent password confirmation, or a fresh Google sign-in for a Google-only user.
    Route::post('settings/email', [EmailChangeController::class, 'store'])
        ->middleware(['maintenance-readonly', 'recent-identity', 'throttle:email-change'])
        ->name('email-change.store');
    Route::post('settings/email/resend', [EmailChangeController::class, 'resend'])
        ->middleware('throttle:email-change-resend')
        ->name('email-change.resend');
    Route::delete('settings/email', [EmailChangeController::class, 'destroy'])->name('email-change.destroy');

    // Password change and first password (HLD A2: unverified users included). Google-only users
    // reach the page without a password to confirm.
    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware('password-if-set')
        ->name('security.edit');
    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');
    Route::post('settings/password/setup', [PasswordSetupController::class, 'store'])
        ->middleware('throttle:password-setup')
        ->name('user-password.setup');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');
    Route::patch('settings/appearance', [AppearanceController::class, 'update'])->name('appearance.update');

    // My Tones (HLD U4): unverified users may manage tones (HLD A2).
    Route::get('tones', [CustomToneController::class, 'index'])->name('tones.index');
    Route::middleware('maintenance-readonly')->group(function () {
        Route::post('tones', [CustomToneController::class, 'store'])->name('tones.store');
        Route::put('tones/{tone}', [CustomToneController::class, 'update'])->whereNumber('tone')->name('tones.update');
        Route::delete('tones/{tone}', [CustomToneController::class, 'destroy'])->whereNumber('tone')->name('tones.destroy');
    });
});

// Only account deletion still needs a verified email (HLD A2).
Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// The link in the email to the new address opens a confirmation page (GET, changes nothing); the
// change is applied only by the POST behind its Confirm button (D-044). Both prove the inbox, work
// without signing in and are exempt from maintenance mode (HLD B6, F-10).
Route::get('settings/email/confirm/{token}', [EmailChangeController::class, 'show'])
    ->middleware('throttle:email-change-confirm')
    ->name('email-change.confirm');
Route::post('settings/email/confirm/{token}', [EmailChangeController::class, 'confirm'])
    ->middleware('throttle:email-change-confirm')
    ->name('email-change.apply');
