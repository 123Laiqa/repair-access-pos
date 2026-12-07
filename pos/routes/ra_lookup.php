<?php
// POS-05 top-bar IMEI / SKU / product lookup, active branch and Box/Row locations.
use App\Http\Controllers\RaLookupController as L;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/pos/lookup', [L::class, 'search'])->middleware('throttle:120,1')->name('ra.lookup');
    Route::post('/pos/active-branch', [L::class, 'setBranch'])->name('ra.active_branch');
    Route::post('/pos/stock-location', [L::class, 'saveLocation'])->name('ra.lookup.location');
});
