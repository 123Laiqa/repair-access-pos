<?php

use App\Http\Controllers\RaBuyingController as C;
use Illuminate\Support\Facades\Route;

// Buying tools (buying-tools switch, off by default). Owners and managers.
Route::middleware(['auth', 'throttle:90,1,ra-buying'])->prefix('pos/purchase-orders')->name('ra.buying.')->group(function () {
    Route::get('/low-stock', [C::class, 'low'])->name('low');
    Route::post('/low-stock', [C::class, 'order'])->name('order');
    Route::post('/products', [C::class, 'product'])->name('product');
    Route::get('/suppliers', [C::class, 'suppliers'])->name('suppliers');
    Route::post('/suppliers/{id}', [C::class, 'supplier'])->whereNumber('id')->name('supplier');
    Route::get('/returns', [C::class, 'returns'])->name('returns');
    Route::post('/{id}/details', [C::class, 'details'])->whereNumber('id')->name('details');
});
