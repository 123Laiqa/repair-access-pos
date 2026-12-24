<?php
// Owner, 18 Dec 2026: price grid look for repair prices and device buy/sell prices. RA_PRICE_GRIDS_ENABLED=false turns it off.
use App\Http\Controllers\RaDevicePriceGridController as G;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:240,1'])->prefix('pos/grids')->group(function () {
    Route::get('/repairs', [G::class, 'repairs'])->name('ra.grid.repairs');
    Route::post('/repairs/cell', [G::class, 'repairCell'])->name('ra.grid.repairs.cell');
    // The repair price sheet's own pages (24 Dec 2026). 404 for a shop not named in RA_REPAIR_PRICE_SHEET_SHOPS.
    Route::get('/repairs/find', [\App\Http\Controllers\RaRepairPriceSheetController::class, 'find'])->name('ra.grid.repairs.find');
    Route::get('/repairs/model/{id}', [\App\Http\Controllers\RaRepairPriceSheetController::class, 'model'])->whereNumber('id')->name('ra.grid.repairs.model');
    Route::post('/repairs/fill', [\App\Http\Controllers\RaRepairPriceSheetController::class, 'fill'])->name('ra.grid.repairs.fill');
    Route::post('/repairs/buy', [\App\Http\Controllers\RaRepairPriceSheetController::class, 'buy'])->middleware('throttle:20,1,ra-part-buy')->name('ra.grid.repairs.buy');
    Route::get('/devices', [G::class, 'devices'])->name('ra.grid.devices');
    // The buy and sell sheet's own actions (24 Dec 2026). 404 for a shop not named in RA_DEVICE_PRICE_SHEET_SHOPS.
    Route::post('/devices/price', [\App\Http\Controllers\RaDevicePriceSheetController::class, 'price'])->name('ra.grid.devices.price');
    Route::post('/devices/fill', [\App\Http\Controllers\RaDevicePriceSheetController::class, 'fill'])->name('ra.grid.devices.fill');
    Route::post('/devices/conditions', [\App\Http\Controllers\RaDevicePriceSheetController::class, 'conditions'])->name('ra.grid.devices.conditions');
    // Accessory prices (24 Dec 2026). 404 for a shop not named in RA_ACCESSORY_PRICE_SHEET_SHOPS.
    Route::get('/accessories', [\App\Http\Controllers\RaAccessoryPriceSheetController::class, 'sheet'])->name('ra.grid.accessories');
    Route::post('/accessories/price', [\App\Http\Controllers\RaAccessoryPriceSheetController::class, 'price'])->name('ra.grid.accessories.price');
    Route::post('/devices/cell', [G::class, 'deviceCell'])->name('ra.grid.devices.cell');
});

// Super Admin: the words for each condition, and how shops are doing with their buy and sell prices.
Route::middleware('auth')->prefix('admin/master-catalogue/buy-and-sell-prices')->group(function () {
    Route::get('/', [\App\Http\Controllers\RaDevicePriceSheetController::class, 'admin'])->name('ra.admin.device-prices');
    Route::post('/', [\App\Http\Controllers\RaDevicePriceSheetController::class, 'words'])->middleware('throttle:30,1')->name('ra.admin.device-prices.words');
});
