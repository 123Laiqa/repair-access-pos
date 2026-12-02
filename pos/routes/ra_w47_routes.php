<?php
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
 \Illuminate\Support\Facades\Route::get('/admin/wholesale/reconciliation', [\App\Http\Controllers\RaWholesaleReconciliationController::class,'adminIndex'])->name('ra.wholesale.reconcile.admin');
 \Illuminate\Support\Facades\Route::post('/admin/wholesale/reconciliation/estimate/{id}', [\App\Http\Controllers\RaWholesaleReconciliationController::class,'create'])->whereNumber('id')->name('ra.wholesale.reconcile.create');
 \Illuminate\Support\Facades\Route::post('/admin/wholesale/reconciliation/case/{id}', [\App\Http\Controllers\RaWholesaleReconciliationController::class,'update'])->whereNumber('id')->name('ra.wholesale.reconcile.update');
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/reconciliation', [\App\Http\Controllers\RaWholesaleReconciliationController::class,'buyerIndex'])->name('ra.wholesale.reconcile.buyer');
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/supplier/reconciliation', [\App\Http\Controllers\RaWholesaleReconciliationController::class,'supplierIndex'])->name('ra.wholesale.reconcile.supplier');
});
