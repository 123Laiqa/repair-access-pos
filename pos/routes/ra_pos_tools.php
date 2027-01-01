<?php

use App\Http\Controllers\RaRepairPriceGridController as G;
use App\Http\Controllers\RaScanStockController as Scan;
use App\Http\Controllers\RaStockWizardController as S;
use Illuminate\Support\Facades\Route;

// Owner's list, 18 Dec 2026: repair prices grid and step-by-step add stock. Each refuses (404) while its switch is off.
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/pos/repair-prices', [G::class, 'index'])->name('ra.repair-grid');
    Route::post('/pos/repair-prices', [G::class, 'save'])->middleware('throttle:60,1')->name('ra.repair-grid.save');

    Route::get('/pos/stock/add', [S::class, 'start'])->name('ra.stock-wizard');
    Route::post('/pos/stock/add/check', [S::class, 'check'])->name('ra.stock-wizard.check');
    Route::post('/pos/stock/add', [S::class, 'save'])->middleware('throttle:30,1')->name('ra.stock-wizard.save');

    // Stock In and Stock Out by IMEI scan (owner, 1 Jan 2027). Selling sits under Checkout, so the same people may open it.
    Route::get('/pos/stock/in', [Scan::class, 'in'])->name('ra.scan-stock.in');
    Route::get('/pos/stock/in/look', [Scan::class, 'inLook'])->middleware('throttle:240,1')->name('ra.scan-stock.in.look');
    Route::get('/pos/stock/in/models', [Scan::class, 'models'])->middleware('throttle:240,1')->name('ra.scan-stock.models');
    Route::post('/pos/stock/in', [Scan::class, 'save'])->middleware('throttle:60,1')->name('ra.scan-stock.save');
    Route::get('/pos/checkout/scan', [Scan::class, 'out'])->name('ra.scan-stock.out');
    Route::get('/pos/checkout/scan/look', [Scan::class, 'outLook'])->middleware('throttle:240,1')->name('ra.scan-stock.out.look');
    Route::post('/pos/checkout/scan/take-out', [Scan::class, 'takeOut'])->middleware('throttle:30,1')->name('ra.scan-stock.take-out');
});
