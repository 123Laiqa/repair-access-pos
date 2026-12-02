<?php
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/supplier/terms',[\App\Http\Controllers\RaWholesaleTermsController::class,'supplierIndex'])->name('ra.wholesale.terms.supplier');
 \Illuminate\Support\Facades\Route::post('/pos/wholesale/supplier/terms/{id}',[\App\Http\Controllers\RaWholesaleTermsController::class,'propose'])->whereNumber('id')->name('ra.wholesale.terms.propose');
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/terms',[\App\Http\Controllers\RaWholesaleTermsController::class,'buyerIndex'])->name('ra.wholesale.terms.buyer');
 \Illuminate\Support\Facades\Route::post('/pos/wholesale/terms/{id}/acknowledge',[\App\Http\Controllers\RaWholesaleTermsController::class,'acknowledge'])->whereNumber('id')->name('ra.wholesale.terms.ack');
 \Illuminate\Support\Facades\Route::get('/admin/wholesale/terms',[\App\Http\Controllers\RaWholesaleTermsController::class,'adminIndex'])->name('ra.wholesale.terms.admin');
});
