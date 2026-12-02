<?php
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function(){
 \Illuminate\Support\Facades\Route::get('/pos/repairs/{id}/internal-custody',[\App\Http\Controllers\RaRepairInternalCustodyController::class,'index'])->whereNumber('id')->name('ra.w103.custody.index');
 \Illuminate\Support\Facades\Route::post('/pos/repairs/{id}/internal-custody',[\App\Http\Controllers\RaRepairInternalCustodyController::class,'requestTransfer'])->whereNumber('id')->name('ra.w103.custody.request');
 \Illuminate\Support\Facades\Route::post('/pos/repairs/{id}/internal-custody/{entry}/decision',[\App\Http\Controllers\RaRepairInternalCustodyController::class,'decide'])->whereNumber('id')->whereNumber('entry')->name('ra.w103.custody.decide');
});
