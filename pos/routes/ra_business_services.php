<?php

use App\Http\Controllers\RaBusinessServicesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/pos/business-services', [RaBusinessServicesController::class, 'index'])->name('ra.business');
    Route::post('/pos/business-services/requests', [RaBusinessServicesController::class, 'store'])->middleware('throttle:20,1')->name('ra.business.store');
    Route::get('/pos/business-services/requests/{ref}', [RaBusinessServicesController::class, 'show'])->name('ra.business.show');
    Route::get('/pos/business-services/approvals/{asset}', [RaBusinessServicesController::class, 'approval'])->whereNumber('asset')->name('ra.business.approval');
    Route::post('/pos/business-services/approvals/{asset}/versions/{version}', [RaBusinessServicesController::class, 'decide'])->whereNumber(['asset', 'version'])->middleware('throttle:30,1')->name('ra.business.decide');
    Route::post('/pos/business-services/requests/{ref}/replies', [RaBusinessServicesController::class, 'reply'])->middleware('throttle:30,1')->name('ra.business.reply');
});
