<?php
// POS-05 top-bar IMEI / SKU / product lookup, active branch and Box/Row locations.
use App\Http\Controllers\RaLookupController as L;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/pos/lookup', [L::class, 'search'])->middleware('throttle:120,1')->name('ra.lookup');
    Route::post('/pos/active-branch', [L::class, 'setBranch'])->name('ra.active_branch');
    Route::post('/pos/stock-location', [L::class, 'saveLocation'])->name('ra.lookup.location');
});

// POS-03 destinations.
Route::middleware('auth')->group(function () {
    Route::get('/pos/website-management', [\App\Http\Controllers\RaHubController::class, 'website'])->name('ra.website.hub');
    Route::get('/pos/marketplace', [\App\Http\Controllers\RaHubController::class, 'marketplace'])->name('ra.hub.marketplace');
    Route::get('/pos/customer-services', [\App\Http\Controllers\RaHubController::class, 'customerServices'])->name('ra.hub.customer_services');
    Route::get('/pos/daily-tips', [\App\Http\Controllers\RaHubController::class, 'tips'])->name('ra.hub.tips');
});
