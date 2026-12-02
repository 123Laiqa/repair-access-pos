<?php
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function(){
 \Illuminate\Support\Facades\Route::get('/pos/repairs/{id}/intake-condition',[\App\Http\Controllers\RaRepairIntakeConditionController::class,'index'])->whereNumber('id')->name('ra.w102.intake.index');
 \Illuminate\Support\Facades\Route::post('/pos/repairs/{id}/intake-condition',[\App\Http\Controllers\RaRepairIntakeConditionController::class,'store'])->whereNumber('id')->name('ra.w102.intake.store');
});
