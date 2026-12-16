<?php

use App\Http\Controllers\RaStocktakeController as C;
use Illuminate\Support\Facades\Route;

// Stocktake while the till stays open (16 Dec 2026). Behind RA_STOCKTAKE, off by default.
Route::middleware('auth')->group(function () {
    Route::get('/pos/stocktake', [C::class, 'index'])->name('ra.stocktake.index');
    Route::post('/pos/stocktake', [C::class, 'store'])->name('ra.stocktake.store');
    Route::get('/pos/stocktake/{id}', [C::class, 'show'])->whereNumber('id')->name('ra.stocktake.show');
    Route::post('/pos/stocktake/{id}/count', [C::class, 'count'])->whereNumber('id')->middleware('throttle:240,1')->name('ra.stocktake.count');
    Route::post('/pos/stocktake/{id}/post', [C::class, 'post'])->whereNumber('id')->name('ra.stocktake.post');
    Route::post('/pos/stocktake/{id}/cancel', [C::class, 'cancel'])->whereNumber('id')->name('ra.stocktake.cancel');
});
