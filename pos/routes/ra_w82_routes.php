<?php
use Illuminate\Support\Facades\Route;
Route::middleware('auth')->group(function(){
    Route::get('/pos/repairs/{id}/qc-handover',[\App\Http\Controllers\RaW82RepairQcHandoverController::class,'show'])->whereNumber('id')->name('ra.w82.qc.show');
    Route::post('/pos/repairs/{id}/qc-checks',[\App\Http\Controllers\RaW82RepairQcHandoverController::class,'record'])->whereNumber('id')->name('ra.w82.qc.record');
    Route::post('/pos/repairs/{id}/qc-approve',[\App\Http\Controllers\RaW82RepairQcHandoverController::class,'approve'])->whereNumber('id')->name('ra.w82.qc.approve');
    Route::post('/pos/repairs/{id}/handover',[\App\Http\Controllers\RaW82RepairQcHandoverController::class,'handover'])->whereNumber('id')->name('ra.w82.handover');
});
