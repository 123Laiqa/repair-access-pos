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
    Route::post('/pos/website-management/steps/{step}', [\App\Http\Controllers\RaHubController::class, 'websiteStep'])
        ->where('step', '[a-z]{2,20}')->middleware('throttle:60,1')->name('ra.website.setup.step');
    Route::get('/pos/marketplace', [\App\Http\Controllers\RaHubController::class, 'marketplace'])->name('ra.hub.marketplace');
    Route::get('/pos/customer-services', [\App\Http\Controllers\RaHubController::class, 'customerServices'])->name('ra.hub.customer_services');
    Route::get('/pos/daily-tips', [\App\Http\Controllers\RaHubController::class, 'tips'])->name('ra.hub.tips');
});

// Business Growth Centre (feature growth-centre).
Route::middleware('auth')->group(function () {
    Route::get('/pos/growth', [\App\Http\Controllers\RaGrowthController::class, 'index'])->name('ra.growth');
    Route::post('/pos/growth/review', [\App\Http\Controllers\RaGrowthController::class, 'review'])->name('ra.growth.review');
    Route::post('/pos/growth/accept', [\App\Http\Controllers\RaGrowthController::class, 'accept'])->middleware('throttle:10,1')->name('ra.growth.accept');
    Route::get('/admin/growth', [\App\Http\Controllers\RaGrowthController::class, 'adminIndex'])->name('ra.admin.growth');
    Route::post('/admin/growth/services/{key}', [\App\Http\Controllers\RaGrowthController::class, 'adminService'])->name('ra.admin.growth.service');
    Route::post('/admin/growth/offers', [\App\Http\Controllers\RaGrowthController::class, 'adminOffer'])->name('ra.admin.growth.offer');
});
