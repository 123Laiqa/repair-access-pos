<?php

use App\Http\Controllers\RaTradeTrackingController;
use Illuminate\Support\Facades\Route;

// Retail <-> trade tracking (18 Dec 2026). Every route 404s while RA_TRADE_TRACKING_ENABLED is off.
Route::middleware('auth')->controller(RaTradeTrackingController::class)->group(function () {
    Route::get('/pos/trade/tracking', 'index')->name('ra.trade.tracking');
    Route::get('/pos/trade/tracking/orders/{id}', 'order')->whereNumber('id')->name('ra.trade.tracking.order');
    Route::post('/pos/trade/tracking/orders/{id}/stage', 'advanceOrder')->whereNumber('id')->middleware('throttle:60,1')->name('ra.trade.tracking.order.stage');
    Route::post('/pos/trade/tracking/jobs/{id}/details', 'jobDetails')->whereNumber('id')->middleware('throttle:60,1')->name('ra.trade.tracking.job.details');
    Route::post('/pos/trade/tracking/jobs/{id}/customer', 'customerUpdate')->whereNumber('id')->middleware('throttle:30,1')->name('ra.trade.tracking.job.customer');
});
