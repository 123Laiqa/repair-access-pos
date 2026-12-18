<?php

use App\Http\Controllers\RaWebsiteSectionsController;
use Illuminate\Support\Facades\Route;

// Trade website batch 1: storefront section switches. The controller 404s while
// RA_TRADE_WEBSITE_ENABLED is off, so the routes exist but do nothing until the flag is on.
Route::middleware('auth')->controller(RaWebsiteSectionsController::class)->group(function () {
    Route::get('/pos/website/sections', 'index')->name('ra.website.sections');
    Route::post('/pos/website/sections/{section}', 'update')->name('ra.website.sections.update');
});

// Trade website batch 2: trade accounts, prices and orders. 404 unless RA_TRADE_WEBSITE_ENABLED and RA_TRADE_ACCOUNTS_ENABLED.
Route::middleware([\App\Http\Middleware\ResolveRegisteredStorefrontDomain::class])->prefix('storefront/account/trade')->controller(\App\Http\Controllers\RaTradeWebsiteAccountController::class)->group(function () {
    Route::get('/', 'show');
    Route::post('apply', 'apply')->middleware('throttle:10,60,trade-apply');
    Route::get('prices', 'prices')->middleware('throttle:60,1,trade-prices');
    Route::post('order', 'order')->middleware('throttle:20,10,trade-order');
    Route::get('orders', 'orders')->middleware('throttle:60,1,trade-orders');
    Route::get('orders/{reference}/invoice', 'invoice')->where('reference', 'TW[A-Za-z0-9]{8}')->middleware('throttle:60,1,trade-orders');
    Route::get('repairs', 'repairs')->middleware('throttle:60,1,trade-orders');
    Route::post('repairs', 'bookRepairs')->middleware('throttle:10,10,trade-repairs');
});
Route::middleware('auth')->controller(\App\Http\Controllers\RaTradeWebsitePosController::class)->group(function () {
    Route::get('/pos/trade-website', 'index')->name('ra.trade-website.accounts');
    Route::post('/pos/trade-website/accounts/{id}', 'review')->whereNumber('id')->middleware('throttle:60,1')->name('ra.trade-website.review');
    Route::post('/pos/trade-website/price-lists/{list}/breaks', 'saveBreaks')->whereNumber('list')->middleware('throttle:30,1')->name('ra.trade-website.breaks');
    Route::post('/pos/trade-website/orders/{id}', 'decideOrder')->whereNumber('id')->middleware('throttle:60,1')->name('ra.trade-website.order');
});
