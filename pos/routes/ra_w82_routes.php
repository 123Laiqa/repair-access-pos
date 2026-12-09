<?php
use Illuminate\Support\Facades\Route;
Route::middleware('auth')->group(function(){
    Route::get('/pos/repairs/{id}/qc-handover',[\App\Http\Controllers\RaW82RepairQcHandoverController::class,'show'])->whereNumber('id')->name('ra.w82.qc.show');
    Route::post('/pos/repairs/{id}/qc-checks',[\App\Http\Controllers\RaW82RepairQcHandoverController::class,'record'])->whereNumber('id')->name('ra.w82.qc.record');
    Route::post('/pos/repairs/{id}/qc-approve',[\App\Http\Controllers\RaW82RepairQcHandoverController::class,'approve'])->whereNumber('id')->name('ra.w82.qc.approve');
    Route::get('/pos/repairs/{id}/pickup-code',[\App\Http\Controllers\RaRepairPickupCodesController::class,'show'])->whereNumber('id')->name('ra.pickup-code.show');
    Route::post('/pos/repairs/{id}/pickup-code',[\App\Http\Controllers\RaRepairPickupCodesController::class,'issue'])->whereNumber('id')->middleware('throttle:20,1')->name('ra.pickup-code.issue');
    Route::post('/pos/repairs/{id}/pickup-code/check',[\App\Http\Controllers\RaRepairPickupCodesController::class,'check'])->whereNumber('id')->middleware('throttle:20,1')->name('ra.pickup-code.check');
    Route::post('/pos/repairs/{id}/handover',[\App\Http\Controllers\RaW82RepairQcHandoverController::class,'handover'])->whereNumber('id')->name('ra.w82.handover');
});
