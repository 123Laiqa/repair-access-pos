<?php

use App\Http\Controllers\RaBulkSalesController;
use Illuminate\Support\Facades\Route;

// 0104 bulk sales: IMEI list check and saved counter carts.
Route::middleware(['auth', 'throttle:60,1,bulk-sales'])->group(function () {
    Route::post('/pos/checkout/bulk-lines', [RaBulkSalesController::class, 'lines'])->name('ra.checkout.bulk_lines');
    Route::post('/pos/checkout/imei-check', [RaBulkSalesController::class, 'check'])->name('ra.checkout.imei_check');
    Route::get('/pos/checkout/drafts', [RaBulkSalesController::class, 'drafts'])->name('ra.checkout.drafts');
    Route::post('/pos/checkout/drafts', [RaBulkSalesController::class, 'save'])->name('ra.checkout.drafts.save');
    Route::post('/pos/checkout/drafts/{id}/discard', [RaBulkSalesController::class, 'discard'])->whereNumber('id')->name('ra.checkout.drafts.discard');
});
