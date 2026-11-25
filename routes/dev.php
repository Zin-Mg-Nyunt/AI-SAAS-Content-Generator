<?php

/*
|--------------------------------------------------------------------------
| Local UI Preview Routes (Stage A, D-010 / D-012)
|--------------------------------------------------------------------------
|
| Loaded from bootstrap/app.php only when PreviewGate::isOpen() (local
| environment AND PREVIEW_UI_ENABLED=true). Pages receive mock props from
| app/Dev/Mock; nothing here touches the database or real services.
|
*/

use App\Dev\Http\PreviewPersona;
use Illuminate\Support\Facades\Route;

Route::middleware(PreviewPersona::class)
    ->prefix('dev/ui')
    ->name('dev.ui.')
    ->group(function () {
        Route::inertia('/', 'dev/Index')->name('index');
        Route::inertia('components', 'dev/Components')->name('components');
        Route::inertia('admin/components', 'dev/admin/Components')->name('admin.components');

        // UI phases A1–A12 add one route per screen here, mirroring the real path
        // (see resources/js/dev/screens.ts) and passing props from app/Dev/Mock.
    });
