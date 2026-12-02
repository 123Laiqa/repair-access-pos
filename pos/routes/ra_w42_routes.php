<?php
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/supplier/stock-updates',[\App\Http\Controllers\RaWholesaleStockRevisionController::class,'supplierIndex'])->name('ra.wholesale.stock.supplier');
 \Illuminate\Support\Facades\Route::post('/pos/wholesale/supplier/stock-updates/{id}',[\App\Http\Controllers\RaWholesaleStockRevisionController::class,'update'])->whereNumber('id')->name('ra.wholesale.stock.update');
 \Illuminate\Support\Facades\Route::get('/admin/wholesale/stock-updates',[\App\Http\Controllers\RaWholesaleStockRevisionController::class,'adminIndex'])->name('ra.wholesale.stock.admin');
});
