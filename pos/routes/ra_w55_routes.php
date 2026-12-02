<?php
\Illuminate\Support\Facades\Route::middleware('auth')->group(function () {
    \Illuminate\Support\Facades\Route::get('/pos/wholesale/supplier/availability-exposure', [\App\Http\Controllers\RaWholesaleExposureController::class, 'supplier'])->name('ra.wholesale.exposure.supplier');
    \Illuminate\Support\Facades\Route::get('/admin/wholesale/availability-exposure', [\App\Http\Controllers\RaWholesaleExposureController::class, 'admin'])->name('ra.wholesale.exposure.admin');
});
