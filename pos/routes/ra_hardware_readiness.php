<?php

use App\Http\Controllers\RaHardwareController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/pos/hardware/sample-receipt', [RaHardwareController::class, 'sampleReceipt'])->name('ra.hardware.sample');
    Route::post('/pos/hardware/checks', [RaHardwareController::class, 'recordCheck'])->name('ra.hardware.checks.store');
});
