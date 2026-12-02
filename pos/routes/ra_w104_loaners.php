<?php
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function(){
 \Illuminate\Support\Facades\Route::get('/pos/repairs/{id}/loaner', [\App\Http\Controllers\RaRepairLoanerController::class,'index'])->whereNumber('id')->name('ra.w104.loaner.index');
 \Illuminate\Support\Facades\Route::post('/pos/repairs/{id}/loaner', [\App\Http\Controllers\RaRepairLoanerController::class,'checkout'])->whereNumber('id')->name('ra.w104.loaner.checkout');
 \Illuminate\Support\Facades\Route::post('/pos/repairs/{id}/loaner/{loan}/return', [\App\Http\Controllers\RaRepairLoanerController::class,'markReturned'])->whereNumber('id')->whereNumber('loan')->name('ra.w104.loaner.return');
});
