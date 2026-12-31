<?php

use App\Http\Controllers\Api\ClientConfigController;
use App\Http\Controllers\Api\ConfigSyncController;
use App\Http\Controllers\Api\FeatureLicenseController;
use App\Http\Controllers\Api\LicensePolicyController;
use App\Http\Controllers\Api\PublicKeyController;
use App\Http\Controllers\Api\V2\LicenseClientController;
use Illuminate\Support\Facades\Route;

/*
 |--------------------------------------------------------------------------
 | API Routes
 |--------------------------------------------------------------------------
 | Laravel 12's bootstrap/app.php (withRouting) already prefixes all routes
 | in this file with `api/`, so we MUST NOT prefix routes here with `api/`
 | again — otherwise URLs become /api/api/platform/v1/... which 404s.
 |
 | Final URLs:
 |   POST  /api/licensing/v1/policy
 |   GET   /api/platform/v1/public-key
 |   POST  /api/platform/v1/config-sync
 |   POST  /api/platform/v1/feature/{activate|deactivate|status}
 |
 | The masterix21/laravel-licensing package self-registers routes under
 | /api/licensing/v1/* (activate, refresh, heartbeat, validate, etc).
 */

Route::prefix('licensing/v1')
    ->middleware('throttle:api')
    ->group(function () {
        Route::post('policy', [LicensePolicyController::class, 'show'])
            ->name('licensing.policy');
    });

Route::prefix('platform/v1')
    ->middleware('throttle:api')
    ->group(function () {
        // Public key endpoint — no auth, used by client apps during install
        Route::get('public-key', [PublicKeyController::class, 'show'])
            ->name('platform.public-key');

        // Client runtime config — no auth, fetched periodically by clients to
        // avoid hardcoding heartbeat interval / grace / timeout in their .env.
        Route::get('client-config', [ClientConfigController::class, 'show'])
            ->name('platform.client-config');
        // Lightweight version hash — client polls every minute and refetches
        // full config only when this hash changes.
        Route::get('client-config/version', [ClientConfigController::class, 'version'])
            ->name('platform.client-config.version');

        // Config sync — ERMv3 fetches signed configs, feature flags, enforcement policy
        Route::post('config-sync', [ConfigSyncController::class, 'sync'])
            ->name('platform.config-sync');

        // Feature license — activate/deactivate individual feature licenses
        Route::post('feature/activate', [FeatureLicenseController::class, 'activate'])
            ->name('platform.feature.activate');
        Route::post('feature/deactivate', [FeatureLicenseController::class, 'deactivate'])
            ->name('platform.feature.deactivate');
        Route::post('feature/status', [FeatureLicenseController::class, 'status'])
            ->name('platform.feature.status');
    });

/*
 | gemilang/license-client (protocol 2). Final URLs: /api/platform/v2/{activate|heartbeat|alert}.
 | Alerts are accepted without a licence key on purpose: an install running without one is the
 | case most worth hearing about.
 */
Route::prefix('platform/v2')->group(function () {
    Route::post('activate', [LicenseClientController::class, 'activate'])
        ->middleware('throttle:20,1')->name('platform.v2.activate');
    Route::post('heartbeat', [LicenseClientController::class, 'heartbeat'])
        ->middleware('throttle:60,1')->name('platform.v2.heartbeat');
    Route::post('alert', [LicenseClientController::class, 'alert'])
        ->middleware('throttle:30,1')->name('platform.v2.alert');
    Route::post('pending', [LicenseClientController::class, 'pending'])
        ->middleware('throttle:120,1')->name('platform.v2.pending');
});
