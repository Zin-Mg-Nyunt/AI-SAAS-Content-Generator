<?php

use App\Http\Controllers\CustomToneController;
use App\Http\Controllers\Settings\AppearanceController;
use App\Http\Controllers\Settings\EmailChangeController;
use App\Http\Controllers\Settings\GoogleAccountController;
use App\Http\Controllers\Settings\PasswordSetupController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\SettingsPageController;
use App\Http\Controllers\Settings\TwoFactorController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    // One Settings page with tabs (HLD A6 U6): /settings?tab=profile|email|password|appearance|two-factor|delete-account.
    Route::get('settings', SettingsPageController::class)->name('settings.edit');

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

    // Password change and first password (HLD A2: unverified users included). Changing a password
    // is a profile change, so it is read-only during maintenance (HLD A2); setting a first password
    // is an account-security flow and stays open (F-10).
    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware(['maintenance-readonly', 'throttle:6,1'])
        ->name('user-password.update');
    Route::post('settings/password/setup', [PasswordSetupController::class, 'store'])
        ->middleware('throttle:password-setup')
        ->name('user-password.setup');

    Route::patch('settings/appearance', [AppearanceController::class, 'update'])->name('appearance.update');

    // My Tones (HLD U4): unverified users may manage tones (HLD A2).
    Route::get('tones', [CustomToneController::class, 'index'])->name('tones.index');
    Route::middleware('maintenance-readonly')->group(function () {
        Route::post('tones', [CustomToneController::class, 'store'])->name('tones.store');
        Route::put('tones/{tone}', [CustomToneController::class, 'update'])->whereNumber('tone')->name('tones.update');
        Route::delete('tones/{tone}', [CustomToneController::class, 'destroy'])->whereNumber('tone')->name('tones.destroy');
    });
});

// Only account deletion still needs a verified email (D-044).
Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Settings → Two-Factor, superadmin only (HLD A5, U6, D-040). Turning 2FA on needs a recent
// password confirmation; the code checks share a limit of 5 per minute. Account-security routes:
// not read-only during maintenance (F-10).
Route::middleware(['auth', 'role:superadmin'])->prefix('settings/two-factor')->name('settings.two-factor.')
    ->controller(TwoFactorController::class)->group(function () {
        Route::post('/', 'store')->middleware(RequirePassword::class)->name('store');
        Route::delete('/', 'destroy')->middleware('throttle:two-factor-manage')->name('destroy');
        Route::middleware('throttle:two-factor-manage')->group(function () {
            Route::post('confirm', 'confirm')->name('confirm');
            Route::post('recovery-codes', 'regenerateRecoveryCodes')->name('recovery-codes');
            Route::post('device', 'startNewDevice')->name('device');
            Route::post('device/confirm', 'confirmNewDevice')->name('device.confirm');
        });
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
