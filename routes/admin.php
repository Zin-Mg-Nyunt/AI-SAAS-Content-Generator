<?php

use App\Domain\Catalog\AdminCatalog;
use App\Http\Controllers\Admin\CatalogController;
use App\Http\Controllers\Admin\ProviderController;
use App\Http\Controllers\Admin\RecordsController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

// Admin area (HLD A7): the superadmin only; the 2FA gate applies while they have 2FA on (D-040).
Route::middleware(['auth', 'role:superadmin'])->prefix('admin')->name('admin.')->group(function () {
    // Dashboard, Contact Messages and Transactions (A7): read-only apart from a message's status.
    Route::controller(RecordsController::class)->group(function () {
        Route::get('/', 'dashboard')->name('dashboard');
        Route::get('messages', 'messages')->name('messages.index');
        Route::patch('messages/{message}', 'updateMessage')->whereNumber('message')->name('messages.update');
        Route::get('transactions', 'transactions')->name('transactions.index');
    });

    // Settings (A7, B5.7): one save per tab, each audited; the logo and favicon go with General.
    Route::prefix('settings')->name('settings.')->controller(SettingsController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('general', 'updateGeneral')->name('general');
        Route::put('registration', 'updateRegistration')->name('registration');
        Route::put('credits', 'updateCredits')->name('credits');
        Route::put('email', 'updateEmail')->name('email');
        Route::put('maintenance', 'updateMaintenance')->name('maintenance');
        Route::post('email/test', 'sendTestEmail')->middleware('throttle:6,1')->name('email.test');
    });

    // AI Providers (A7, B5.5): configuration, the active model and Test Connection; every change audited.
    Route::prefix('providers')->name('providers.')->controller(ProviderController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/', 'storeProvider')->name('store');
        Route::put('{provider}', 'updateProvider')->whereNumber('provider')->name('update');
        Route::put('{provider}/enabled', 'setProviderEnabled')->whereNumber('provider')->name('enabled');
        Route::post('{provider}/test', 'test')->whereNumber('provider')->middleware('throttle:6,1')->name('test');
        Route::post('models', 'storeModel')->name('models.store');
        Route::put('models/{model}', 'updateModel')->whereNumber('model')->name('models.update');
        Route::put('models/{model}/enabled', 'setModelEnabled')->whereNumber('model')->name('models.enabled');
        Route::put('models/{model}/active', 'activateModel')->whereNumber('model')->name('models.active');
    });

    // Users (B5.3, B5.4): actions refuse a superadmin target (D-039).
    Route::prefix('users')->name('users.')->controller(UserController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{user}', 'show')->whereNumber('user')->name('show');
        Route::post('{user}/suspensions', 'suspend')->whereNumber('user')->name('suspend');
        Route::delete('{user}/suspensions', 'unsuspend')->whereNumber('user')->name('unsuspend');
        Route::post('{user}/credit-adjustments', 'adjustCredits')->whereNumber('user')->name('credits');
        Route::delete('{user}', 'destroy')->whereNumber('user')->name('destroy');
    });

    // Catalog (B5.1, B5.2): every change audited; the order is saved in one request.
    Route::controller(CatalogController::class)->group(function () {
        Route::get('templates', 'templates')->name('templates.index');
        Route::post('templates', 'storeTemplate')->name('templates.store');
        Route::put('templates/{template}', 'updateTemplate')->whereNumber('template')->name('templates.update');
        Route::post('categories', 'storeCategory')->name('categories.store');
        Route::put('categories/{category}', 'updateCategory')->whereNumber('category')->name('categories.update');
        Route::get('tones', 'tones')->name('tones.index');
        Route::post('tones', 'storeTone')->name('tones.store');
        Route::put('tones/{tone}', 'updateTone')->whereNumber('tone')->name('tones.update');
        Route::get('packages', 'packages')->name('packages.index');
        Route::post('packages', 'storePackage')->name('packages.store');
        Route::put('packages/{package}', 'updatePackage')->whereNumber('package')->name('packages.update');

        Route::prefix('{kind}')->whereIn('kind', array_keys(AdminCatalog::KINDS))->name('catalog.')->group(function () {
            Route::post('reorder', 'reorder')->name('reorder');
            Route::patch('{id}/active', 'setActive')->whereNumber('id')->name('active');
            Route::delete('{id}', 'destroy')->whereNumber('id')->name('destroy');
        });
    });
});
