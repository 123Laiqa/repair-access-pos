<?php
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function(){
 \Illuminate\Support\Facades\Route::get('/pos/loaner-assets',[\App\Http\Controllers\RaLoanerAssetController::class,'index'])->name('ra.w105.assets.index');
 \Illuminate\Support\Facades\Route::post('/pos/loaner-assets',[\App\Http\Controllers\RaLoanerAssetController::class,'store'])->name('ra.w105.assets.store');
 \Illuminate\Support\Facades\Route::post('/pos/loaner-assets/{asset}/update',[\App\Http\Controllers\RaLoanerAssetController::class,'update'])->whereNumber('asset')->name('ra.w105.assets.update');
});
