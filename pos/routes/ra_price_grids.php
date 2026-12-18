<?php
// Owner, 18 Dec 2026: price grid look for repair prices and device buy/sell prices. RA_PRICE_GRIDS_ENABLED=false turns it off.
use App\Http\Controllers\RaDevicePriceGridController as G;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:240,1'])->prefix('pos/grids')->group(function () {
    Route::get('/repairs', [G::class, 'repairs'])->name('ra.grid.repairs');
    Route::post('/repairs/cell', [G::class, 'repairCell'])->name('ra.grid.repairs.cell');
    Route::get('/devices', [G::class, 'devices'])->name('ra.grid.devices');
    Route::post('/devices/cell', [G::class, 'deviceCell'])->name('ra.grid.devices.cell');
});
