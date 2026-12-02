<?php
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
 \Illuminate\Support\Facades\Route::get('/admin/wholesale/fee-estimates',[\App\Http\Controllers\RaWholesaleFeeEstimateController::class,'adminIndex'])->name('ra.wholesale.fees.admin');
 \Illuminate\Support\Facades\Route::post('/admin/wholesale/fee-estimates/order/{id}',[\App\Http\Controllers\RaWholesaleFeeEstimateController::class,'create'])->whereNumber('id')->name('ra.wholesale.fees.create');
 \Illuminate\Support\Facades\Route::post('/admin/wholesale/fee-estimates/{id}/decide',[\App\Http\Controllers\RaWholesaleFeeEstimateController::class,'decide'])->whereNumber('id')->name('ra.wholesale.fees.decide');
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/fee-estimates',[\App\Http\Controllers\RaWholesaleFeeEstimateController::class,'buyerIndex'])->name('ra.wholesale.fees.buyer');
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/supplier/fee-estimates',[\App\Http\Controllers\RaWholesaleFeeEstimateController::class,'supplierIndex'])->name('ra.wholesale.fees.supplier');
});
