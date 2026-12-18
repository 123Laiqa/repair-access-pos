<?php
// Owner, 18 Dec 2026: spreadsheet-style price grid (models down the left, parts across the top, click a cell to change it).
// On for SPT's allowlisted shop, or every shop with RA_PRICE_GRID_ENABLED. Changes reach SPT through the two-way sync.
use App\Http\Controllers\RaPriceGridController as G;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:240,1'])->prefix('pos/price-grid')->group(function () {
    Route::get('/', [G::class, 'index'])->name('ra.price-grid');
    Route::post('/product', [G::class, 'add'])->middleware('throttle:60,1')->name('ra.price-grid.add');
    Route::post('/fill', [G::class, 'fill'])->middleware('throttle:30,1')->name('ra.price-grid.fill');
    Route::post('/cell', [G::class, 'cell'])->middleware('throttle:240,1')->name('ra.price-grid.cell');
});
