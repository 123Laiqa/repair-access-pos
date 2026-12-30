<?php

use App\Http\Controllers\RaPhoneGridController as G;
use Illuminate\Support\Facades\Route;

// The price grid and the phones in stock. 404 for a shop that config/ra_phone_layout.php does not name.
Route::middleware('auth')->controller(G::class)->group(function () {
    Route::get('/pos/phones/grid-prices', 'gridPage')->name('ra.phones.grid');
    Route::post('/pos/phones/grid-prices/check', 'gridAsk')->middleware('throttle:240,1,ra-phones-grid')->name('ra.phones.grid.check');
    Route::post('/pos/phones/grid-prices', 'gridSave')->middleware('throttle:60,1,ra-phones-edit')->name('ra.phones.grid.save');
    Route::post('/pos/checkout/phone-prices', 'tillPrices')->middleware('throttle:240,1,ra-phones-till')->name('ra.checkout.phone_prices');
});
