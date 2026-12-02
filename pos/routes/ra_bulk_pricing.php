<?php

use App\Http\Controllers\RaBulkPricingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/pos/pricing/bulk', [RaBulkPricingController::class, 'index'])->name('ra.pricing.bulk');
    Route::post('/pos/pricing/bulk', [RaBulkPricingController::class, 'apply'])->middleware('throttle:30,1')->name('ra.pricing.bulk.apply');
});
