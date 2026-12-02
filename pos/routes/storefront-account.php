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
