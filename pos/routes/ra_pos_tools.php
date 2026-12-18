<?php

use App\Http\Controllers\RaRepairPriceGridController as G;
use App\Http\Controllers\RaStockWizardController as S;
use Illuminate\Support\Facades\Route;

// Owner's list, 18 Dec 2026: repair prices grid and step-by-step add stock. Each refuses (404) while its switch is off.
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/pos/repair-prices', [G::class, 'index'])->name('ra.repair-grid');
    Route::post('/pos/repair-prices', [G::class, 'save'])->middleware('throttle:60,1')->name('ra.repair-grid.save');

    Route::get('/pos/stock/add', [S::class, 'start'])->name('ra.stock-wizard');
    Route::post('/pos/stock/add/check', [S::class, 'check'])->name('ra.stock-wizard.check');
    Route::post('/pos/stock/add', [S::class, 'save'])->middleware('throttle:30,1')->name('ra.stock-wizard.save');
});
