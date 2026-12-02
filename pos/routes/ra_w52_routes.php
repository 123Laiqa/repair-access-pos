<?php
\Illuminate\Support\Facades\Route::middleware('auth')->group(function () {
    \Illuminate\Support\Facades\Route::get('/pos/wholesale/grn-readiness', [\App\Http\Controllers\RaWholesaleReceiptReadinessController::class,'buyer'])->name('ra.wholesale.grnreadiness.buyer');
    \Illuminate\Support\Facades\Route::get('/admin/wholesale/grn-readiness', [\App\Http\Controllers\RaWholesaleReceiptReadinessController::class,'admin'])->name('ra.wholesale.grnreadiness.admin');
});
