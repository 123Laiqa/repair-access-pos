<?php

use App\Http\Controllers\RetailMobileController;
use App\Http\Controllers\StorefrontAccountController;
use App\Http\Middleware\EnsureRetailMobileEnabled;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1/retail')->middleware([EnsureRetailMobileEnabled::class, 'throttle:90,1,retail-mobile'])
    ->group(function () {
        Route::get('catalogue', [RetailMobileController::class, 'catalogue']);
        Route::post('requests', [RetailMobileController::class, 'submit'])->middleware('throttle:20,1,retail-mobile-create');
        Route::get('requests/{reference}', [StorefrontAccountController::class, 'status'])
            ->where('reference', '(ORD|TRD|REP)-[A-Fa-f0-9]{12}');
        Route::prefix('account')->controller(StorefrontAccountController::class)->group(function () {
            Route::get('session', 'sessionState');
            Route::post('code', 'start')->middleware('throttle:6,15,retail-send');
            Route::post('verify', 'verify')->middleware('throttle:20,10,retail-verify');
            Route::get('history', 'history');
            Route::post('claim', 'claim')->middleware('throttle:30,10,retail-claim');
            Route::post('settings', 'saveSettings');
        });
    });
// Let a device clear its customer session even after the shop switches the app off.
Route::post('api/v1/retail/account/logout', [StorefrontAccountController::class, 'logout'])
    ->middleware('throttle:90,1,retail-mobile-logout');

// Customer Support v1: same verified session; mobile feature gate remains in force.
Route::prefix('api/v1/retail/account/support')->middleware([\App\Http\Middleware\EnsureRetailMobileEnabled::class, 'throttle:30,1,retail-mobile-support'])
    ->controller(\App\Http\Controllers\RaCustomerSupportController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'create');
        Route::get('{id}', 'show')->whereNumber('id');
        Route::post('{id}/reply', 'reply')->whereNumber('id');
    });
