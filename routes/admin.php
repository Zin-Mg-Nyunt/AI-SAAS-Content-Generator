<?php

use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

// Admin area (HLD A7): the superadmin only; the 2FA gate applies while they have 2FA on (D-040).
Route::middleware(['auth', 'role:superadmin'])->prefix('admin')->name('admin.')->group(function () {
    // Users (B5.3, B5.4): actions refuse a superadmin target (D-039).
    Route::prefix('users')->name('users.')->controller(UserController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{user}', 'show')->whereNumber('user')->name('show');
        Route::post('{user}/suspensions', 'suspend')->whereNumber('user')->name('suspend');
        Route::delete('{user}/suspensions', 'unsuspend')->whereNumber('user')->name('unsuspend');
        Route::post('{user}/credit-adjustments', 'adjustCredits')->whereNumber('user')->name('credits');
        Route::delete('{user}', 'destroy')->whereNumber('user')->name('destroy');
    });
});
