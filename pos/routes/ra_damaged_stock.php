<?php

use App\Http\Controllers\RaDamagedStockController as C;
use Illuminate\Support\Facades\Route;

// Damaged and expired stock, per supplier. Each shop switches it on under Plugins.
Route::middleware(['auth', 'throttle:120,1,damaged-stock'])->prefix('pos/damaged-stock')->name('ra.damaged-stock.')->group(function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::get('/products', [C::class, 'products'])->name('products');
    Route::get('/export', [C::class, 'export'])->name('export');
    Route::post('/', [C::class, 'store'])->name('store');
    Route::post('/update', [C::class, 'update'])->name('update');
});
