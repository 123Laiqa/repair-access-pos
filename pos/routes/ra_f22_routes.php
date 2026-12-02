<?php
// Void request review and owner-controlled withdrawal.
\Illuminate\Support\Facades\Route::middleware('auth')->get(
    '/pos/financial/void-readiness',
    [\App\Http\Controllers\RaVoidReadinessController::class, 'index']
)->name('ra.financial.void-readiness');
\Illuminate\Support\Facades\Route::middleware('auth')->post(
    '/pos/financial/void-requests/{id}/cancel',
    [\App\Http\Controllers\RaVoidReadinessController::class, 'cancel']
)->whereNumber('id')->name('ra.financial.void.cancel');
