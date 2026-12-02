<?php
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/intake-drafts',[\App\Http\Controllers\RaWholesaleIntakeController::class,'buyerIndex'])->name('ra.wholesale.intake.buyer');
 \Illuminate\Support\Facades\Route::post('/pos/wholesale/intake-drafts/{id}',[\App\Http\Controllers\RaWholesaleIntakeController::class,'buyerStore'])->whereNumber('id')->name('ra.wholesale.intake.store');
 \Illuminate\Support\Facades\Route::get('/admin/wholesale/intake-drafts',[\App\Http\Controllers\RaWholesaleIntakeController::class,'adminIndex'])->name('ra.wholesale.intake.admin');
});
