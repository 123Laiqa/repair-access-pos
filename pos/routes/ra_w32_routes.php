<?php
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/supplier/handoffs',[\App\Http\Controllers\RaWholesaleHandoffController::class,'supplierIndex'])->name('ra.wholesale.handoffs.supplier');
 \Illuminate\Support\Facades\Route::post('/pos/wholesale/supplier/handoffs/{id}',[\App\Http\Controllers\RaWholesaleHandoffController::class,'supplierUpdate'])->whereNumber('id')->name('ra.wholesale.handoffs.update');
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/handoffs',[\App\Http\Controllers\RaWholesaleHandoffController::class,'buyerIndex'])->name('ra.wholesale.handoffs.buyer');
 \Illuminate\Support\Facades\Route::post('/pos/wholesale/handoffs/{id}/confirm',[\App\Http\Controllers\RaWholesaleHandoffController::class,'buyerConfirm'])->whereNumber('id')->name('ra.wholesale.handoffs.confirm');
 \Illuminate\Support\Facades\Route::get('/admin/wholesale/handoffs',[\App\Http\Controllers\RaWholesaleHandoffController::class,'adminIndex'])->name('ra.wholesale.handoffs.admin');
});
