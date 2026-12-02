<?php

use App\Http\Controllers\RaCustomerRecordsController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::match(['get', 'post', 'patch'], '/pos/customer-records/review', [RaCustomerRecordsController::class, 'review'])
        ->name('ra.customer-records.review');
    Route::get('/pos/customer-records/{id}', [RaCustomerRecordsController::class, 'show'])
        ->whereNumber('id')->name('ra.customer-records.show');
    Route::post('/pos/customer-records/{id}/consent', [RaCustomerRecordsController::class, 'consent'])
        ->whereNumber('id')->name('ra.customer-records.consent');
});
