<?php
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/intake-inspections',[\App\Http\Controllers\RaWholesaleIntakeInspectionController::class,'buyerIndex'])->name('ra.wholesale.inspection.buyer');
 \Illuminate\Support\Facades\Route::post('/pos/wholesale/intake-inspections/{draftId}',[\App\Http\Controllers\RaWholesaleIntakeInspectionController::class,'buyerStore'])->whereNumber('draftId')->name('ra.wholesale.inspection.store');
 \Illuminate\Support\Facades\Route::get('/admin/wholesale/intake-inspections',[\App\Http\Controllers\RaWholesaleIntakeInspectionController::class,'adminIndex'])->name('ra.wholesale.inspection.admin');
});
