<?php
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/grn-handoff',[\App\Http\Controllers\RaWholesaleGrnHandoffController::class,'buyerIndex'])->name('ra.wholesale.grnlink.buyer');
 \Illuminate\Support\Facades\Route::post('/pos/wholesale/grn-handoff/{inspectionId}',[\App\Http\Controllers\RaWholesaleGrnHandoffController::class,'store'])->whereNumber('inspectionId')->name('ra.wholesale.grnlink.store');
 \Illuminate\Support\Facades\Route::get('/admin/wholesale/grn-handoff',[\App\Http\Controllers\RaWholesaleGrnHandoffController::class,'adminIndex'])->name('ra.wholesale.grnlink.admin');
});
