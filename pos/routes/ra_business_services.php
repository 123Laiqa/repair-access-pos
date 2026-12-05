<?php

use App\Http\Controllers\RaBusinessServicesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/pos/business-services', [RaBusinessServicesController::class, 'index'])->name('ra.business');
    Route::post('/pos/business-services/requests', [RaBusinessServicesController::class, 'store'])->middleware('throttle:20,1')->name('ra.business.store');
    Route::get('/pos/business-services/requests/{ref}', [RaBusinessServicesController::class, 'show'])->name('ra.business.show');
    Route::post('/pos/business-services/requests/{ref}/replies', [RaBusinessServicesController::class, 'reply'])->middleware('throttle:30,1')->name('ra.business.reply');
});
