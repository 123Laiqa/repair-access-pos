<?php

use App\Http\Controllers\RaPriceListController;
use Illuminate\Support\Facades\Route;

// Trade POS (13 Dec 2026): customer price lists, the counter's price quote, trade-only app prices and Bulk Stock Add.
Route::middleware('auth')->controller(RaPriceListController::class)->group(function () {
    Route::get('/pos/price-lists', 'index')->name('ra.price-lists.index');
    Route::post('/pos/price-lists', 'store')->middleware('throttle:30,1')->name('ra.price-lists.store');
    Route::post('/pos/price-lists/counter-default', 'counterDefault')->name('ra.price-lists.counter-default');
    Route::post('/pos/price-lists/app-prices', 'appPrices')->name('ra.price-lists.app-prices');
    Route::post('/pos/price-lists/website-prices', 'websitePrices')->middleware('throttle:30,1')->name('ra.price-lists.website-prices');
    Route::post('/pos/price-lists/trade-buyers', 'approveBuyer')->middleware('throttle:30,1')->name('ra.price-lists.buyers.approve');
    Route::post('/pos/price-lists/trade-buyers/{id}/revoke', 'revokeBuyer')->whereNumber('id')->name('ra.price-lists.buyers.revoke');
    Route::post('/pos/price-lists/quote', 'quote')->middleware('throttle:120,1')->name('ra.price-lists.quote');
    Route::post('/pos/price-lists/{id}', 'update')->whereNumber('id')->name('ra.price-lists.update');
    Route::post('/pos/price-lists/{id}/items', 'item')->whereNumber('id')->middleware('throttle:120,1')->name('ra.price-lists.item');
    Route::post('/pos/customers/{customer}/price-list', 'assign')->whereNumber('customer')->name('ra.price-lists.assign');
});

// Trade prices, for traders (27 Dec 2026): their own price levels side by side.
Route::middleware('auth')->controller(\App\Http\Controllers\RaTradePricesController::class)->group(function () {
    Route::get('/pos/price-lists/trade', 'index')->name('ra.price-lists.trade');
    Route::post('/pos/price-lists/trade/cell', 'cell')->middleware('throttle:240,1')->name('ra.price-lists.trade.cell');
    Route::post('/pos/price-lists/trade/name', 'rename')->middleware('throttle:60,1')->name('ra.price-lists.trade.name');
    Route::post('/pos/price-lists/trade/add', 'add')->middleware('throttle:60,1')->name('ra.price-lists.trade.add');
    Route::post('/pos/price-lists/trade/level', 'level')->middleware('throttle:30,1')->name('ra.price-lists.trade.level');
    Route::post('/pos/price-lists/trade/pick', 'pick')->middleware('throttle:60,1')->name('ra.price-lists.trade.pick');
});

// Trade POS Bulk Stock Add (owner and manager; under Stock so the Stock switch applies).
Route::middleware('auth')->controller(\App\Http\Controllers\RaBulkStockController::class)->group(function () {
    Route::get('/pos/inventory/bulk-add', 'index')->name('ra.stock.bulk-add');
    Route::post('/pos/inventory/bulk-add/preview', 'preview')->middleware('throttle:30,1')->name('ra.stock.bulk-add.preview');
    Route::post('/pos/inventory/bulk-add/confirm', 'confirm')->middleware('throttle:30,1')->name('ra.stock.bulk-add.confirm');
});
