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

// One price page (26 Dec 2026). 404 for a shop not named in RA_PRICE_PAGE_SHOPS.
Route::middleware(['auth', 'throttle:240,1'])->prefix('pos/prices/manage')->where(['kind' => 'types|brands|models'])->controller(\App\Http\Controllers\RaPriceModelsController::class)->group(function () {
    Route::get('/{kind}', 'page')->name('ra.prices.manage');
    Route::post('/{kind}', 'save')->name('ra.prices.manage.save');
    Route::post('/{kind}/add', 'add')->name('ra.prices.manage.add');
    Route::post('/{kind}/{id}/picture', 'picture')->whereNumber('id')->name('ra.prices.manage.picture');
    Route::post('/models/{id}/year', 'year')->whereNumber('id')->name('ra.prices.manage.year');
});
Route::middleware(['auth', 'throttle:240,1'])->prefix('pos/stock/list')->controller(\App\Http\Controllers\RaPriceStockController::class)->group(function () {
    Route::get('/{tab?}', 'page')->whereIn('tab', ['devices', 'accessories'])->name('ra.price-stock');
    Route::post('/devices', 'add')->name('ra.price-stock.add');
    Route::post('/devices/units', 'units')->name('ra.price-stock.units');
    Route::post('/accessories/{id}', 'count')->whereNumber('id')->name('ra.price-stock.count');
});
Route::middleware(['auth', 'throttle:240,1'])->prefix('pos/prices/accessories')->controller(\App\Http\Controllers\RaPriceAccessoriesController::class)->group(function () {
    Route::get('/', 'page')->name('ra.prices.accessories');
    Route::post('/cell', 'cell')->name('ra.prices.accessories.cell');
    Route::post('/start', 'start')->name('ra.prices.accessories.start');
    Route::get('/find', 'find')->name('ra.prices.accessories.find');
    Route::post('/find', 'saveFind')->name('ra.prices.accessories.find.save');
    Route::post('/fill', 'fill')->name('ra.prices.accessories.fill');
    Route::post('/categories', 'category')->name('ra.prices.accessories.category');
    Route::post('/categories/{id}/up', 'up')->whereNumber('id')->name('ra.prices.accessories.up');
    Route::post('/item/{id}', 'item')->whereNumber('id')->name('ra.prices.accessories.item');
    Route::post('/types', 'type')->name('ra.prices.accessories.type');
    Route::get('/sort', 'sorting')->name('ra.prices.accessories.sort');
    Route::post('/sort', 'sort')->name('ra.prices.accessories.sort.go');
    Route::post('/sort/undo', 'unsort')->name('ra.prices.accessories.sort.undo');
    Route::get('/check', 'check')->name('ra.prices.accessories.check');
    Route::post('/live', 'live')->name('ra.prices.accessories.live');
    Route::post('/undo', 'undo')->name('ra.prices.accessories.undo');
});
// A shop's own price search, for each tab (27 Dec 2026).
Route::middleware(['auth', 'throttle:120,1'])->prefix('pos/prices/search')->where(['tab' => 'repairs|buy|sell|accessories'])->controller(\App\Http\Controllers\RaPriceSearchController::class)->group(function () {
    Route::post('/{tab}/ask', 'ask')->middleware('throttle:12,1,ra-price-ask')->name('ra.prices.search.ask');
    Route::post('/{tab}', 'save')->name('ra.prices.search.save');
    Route::post('/{tab}/stop', 'stop')->name('ra.prices.search.stop');
});
Route::middleware(['auth', 'throttle:240,1'])->prefix('pos/prices')->where(['tab' => 'repairs|buy|sell'])->controller(\App\Http\Controllers\RaPricePageController::class)->group(function () {
    Route::get('/{tab?}', 'page')->name('ra.prices');
    Route::post('/{tab}/cell', 'cell')->name('ra.prices.cell');
    Route::post('/{tab}/fill', 'fill')->name('ra.prices.fill');
    Route::post('/{tab}/column', 'column')->name('ra.prices.column');
    Route::get('/{tab}/words', 'grades')->name('ra.prices.words');
    Route::post('/{tab}/words', 'saveGrades')->name('ra.prices.words.save');
    Route::get('/{tab}/check', 'check')->name('ra.prices.check');
    Route::post('/{tab}/live', 'live')->name('ra.prices.live');
    Route::post('/{tab}/undo', 'undo')->name('ra.prices.undo');
});

// Super Admin: the words for each condition, and how shops are doing with their buy and sell prices.
Route::middleware('auth')->prefix('admin/master-catalogue/buy-and-sell-prices')->group(function () {
    Route::get('/', [\App\Http\Controllers\RaDevicePriceSheetController::class, 'admin'])->name('ra.admin.device-prices');
    Route::post('/', [\App\Http\Controllers\RaDevicePriceSheetController::class, 'words'])->middleware('throttle:30,1')->name('ra.admin.device-prices.words');
});
