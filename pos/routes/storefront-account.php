<?php

use App\Http\Controllers\StorefrontAccountController;
use Illuminate\Support\Facades\Route;

Route::prefix('storefront/account')->controller(StorefrontAccountController::class)->group(function () {
    Route::get('session', 'sessionState');
    Route::post('code', 'start')->middleware('throttle:6,15,retail-send');
    Route::post('verify', 'verify')->middleware('throttle:20,10,retail-verify');
    Route::post('claim', 'claim')->middleware('throttle:30,10,retail-claim');
    Route::get('history', 'history');
    Route::post('settings', 'saveSettings');
    Route::post('logout', 'logout');
});

// Customer Support v1: storefront session and tenant-scoped routes.
Route::prefix('storefront/account/support')->middleware('throttle:30,1,retail-customer-support')
    ->controller(\App\Http\Controllers\RaCustomerSupportController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'create');
        Route::get('{id}', 'show')->whereNumber('id');
        Route::post('{id}/reply', 'reply')->whereNumber('id');
    });
