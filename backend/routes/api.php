<?php

use App\Modules\Core\Http\HealthController;
use App\Modules\Identity\Http\Controllers\AuthController;
use App\Modules\Identity\Http\Controllers\MeController;
use App\Modules\Organization\Http\Controllers\OrganizationController;
use Illuminate\Support\Facades\Route;

/*
| API SIGRH v1 — docs/architecture/03-specification-api.md et openapi.yaml.
| Préfixe /api/v1 (bootstrap/app.php).
*/

Route::get('health', HealthController::class)->name('health');

Route::post('auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:login')
    ->name('auth.login');

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    // Routes utilisables sans institution active (compte national sans rattachement).
    Route::middleware('organization:optional')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::put('me/locale', [MeController::class, 'updateLocale'])->name('me.locale');
        Route::get('organizations', [OrganizationController::class, 'index'])->name('organizations.index');
    });

    // Routes métier : institution active obligatoire.
    Route::middleware('organization')->group(function () {
        Route::get('organizations/{organization}', [OrganizationController::class, 'show'])
            ->whereUuid('organization')->name('organizations.show');
        Route::get('sites', [OrganizationController::class, 'sites'])->name('sites.index');
    });
});
