<?php

use App\Modules\Core\Http\HealthController;
use App\Modules\Identity\Http\Controllers\Admin\RoleController;
use App\Modules\Identity\Http\Controllers\Admin\UserController;
use App\Modules\Identity\Http\Controllers\AuthController;
use App\Modules\Identity\Http\Controllers\MeController;
use App\Modules\Organization\Http\Controllers\DepartmentController;
use App\Modules\Organization\Http\Controllers\JobCategoryController;
use App\Modules\Organization\Http\Controllers\JobGradeController;
use App\Modules\Organization\Http\Controllers\OrganizationController;
use App\Modules\Organization\Http\Controllers\OrgUnitTypeController;
use App\Modules\Organization\Http\Controllers\PlatformOrganizationController;
use App\Modules\Organization\Http\Controllers\PositionController;
use App\Modules\Organization\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

/*
| API SIGRH v1 — docs/architecture/03-specification-api.md et openapi.yaml.
| Préfixe /api/v1 (bootstrap/app.php).
*/

Route::get('health', HealthController::class)->name('health');

// ---------------------------------------------------------------- authentification (public)
Route::middleware('throttle:login')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
    Route::post('auth/mfa/verify', [AuthController::class, 'verifyMfa'])->name('auth.mfa.verify');
});
Route::middleware('throttle:password')->group(function () {
    Route::post('auth/password/forgot', [AuthController::class, 'forgotPassword'])->name('auth.password.forgot');
    Route::post('auth/password/check', [AuthController::class, 'inspectResetToken'])->name('auth.password.check');
    Route::post('auth/password/reset', [AuthController::class, 'resetPassword'])->name('auth.password.reset');
});

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    // Routes utilisables sans institution active (compte national sans rattachement).
    Route::middleware('organization:optional')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::put('me/locale', [MeController::class, 'updateLocale'])->name('me.locale');
        Route::put('me/password', [MeController::class, 'changePassword'])->middleware('throttle:password')->name('me.password');
        Route::get('me/mfa', [MeController::class, 'mfaStatus'])->name('me.mfa');
        Route::post('me/mfa/setup', [MeController::class, 'mfaSetup'])->name('me.mfa.setup');
        Route::post('me/mfa/confirm', [MeController::class, 'mfaConfirm'])->middleware('throttle:mfa')->name('me.mfa.confirm');
        Route::post('me/mfa/disable', [MeController::class, 'mfaDisable'])->middleware('throttle:mfa')->name('me.mfa.disable');
        Route::post('me/mfa/recovery-codes', [MeController::class, 'mfaRecoveryCodes'])->middleware('throttle:mfa')->name('me.mfa.recovery');
        Route::get('organizations', [OrganizationController::class, 'index'])->name('organizations.index');
        Route::get('provinces', [OrganizationController::class, 'provinces'])->name('provinces.index');

        // Administration nationale (multi-organisations).
        Route::get('platform/organizations', [PlatformOrganizationController::class, 'index'])->name('platform.organizations.index');
        Route::post('platform/organizations', [PlatformOrganizationController::class, 'store'])->name('platform.organizations.store');
        Route::patch('platform/organizations/{organization}', [PlatformOrganizationController::class, 'update'])->name('platform.organizations.update');
    });

    // Routes métier : institution active obligatoire.
    Route::middleware('organization')->group(function () {
        Route::get('organizations/current', [OrganizationController::class, 'current'])->name('organizations.current');
        Route::get('organizations/{organization}', [OrganizationController::class, 'show'])
            ->whereUuid('organization')->name('organizations.show');

        // M02 Organisation et structure administrative
        Route::apiResource('sites', SiteController::class);
        Route::apiResource('org-unit-types', OrgUnitTypeController::class)->parameters(['org-unit-types' => 'id']);
        Route::post('departments/{department}/close', [DepartmentController::class, 'close'])->name('departments.close');
        Route::apiResource('departments', DepartmentController::class);
        Route::apiResource('job-categories', JobCategoryController::class)->parameters(['job-categories' => 'id']);
        Route::apiResource('job-grades', JobGradeController::class)->parameters(['job-grades' => 'id']);
        Route::apiResource('positions', PositionController::class);

        // M01 Administration : utilisateurs, rôles, permissions
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::get('users/{user}', [UserController::class, 'show'])->name('users.show');
        Route::patch('users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::put('users/{user}/roles', [UserController::class, 'updateRoles'])->name('users.roles');
        Route::post('users/{user}/unlock', [UserController::class, 'unlock'])->name('users.unlock');
        Route::post('users/{user}/reset-mfa', [UserController::class, 'resetMfa'])->name('users.reset_mfa');
        Route::post('users/{user}/invitation', [UserController::class, 'resendInvitation'])->name('users.invitation');
        Route::get('permissions', [RoleController::class, 'permissions'])->name('permissions.index');
        Route::apiResource('roles', RoleController::class);
    });
});
