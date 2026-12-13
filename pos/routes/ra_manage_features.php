<?php

use App\Http\Controllers\RaManageFeaturesController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->controller(RaManageFeaturesController::class)->group(function () {
    Route::get('/pos/manage-features', 'index')->name('ra.features.shop');
    Route::post('/pos/manage-features/trade-preset', 'tradePreset')->middleware('throttle:20,1')->name('ra.features.trade_preset');
    Route::post('/pos/manage-features/{feature}', 'preference')->name('ra.features.preference');
    Route::get('/admin/manage-features', 'admin')->name('ra.features.admin');
    Route::post('/admin/manage-features/plans/{plan?}', 'plan')->whereNumber('plan')->name('ra.features.plan');
    Route::post('/admin/manage-features/shops/{shop}', 'assign')->whereNumber('shop')->name('ra.features.assign');
});
