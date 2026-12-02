<?php
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/supplier/csv-import',[\App\Http\Controllers\RaWholesaleCsvImportController::class,'index'])->name('ra.wholesale.csv.index');
 \Illuminate\Support\Facades\Route::post('/pos/wholesale/supplier/csv-import/preview',[\App\Http\Controllers\RaWholesaleCsvImportController::class,'preview'])->name('ra.wholesale.csv.preview');
 \Illuminate\Support\Facades\Route::post('/pos/wholesale/supplier/csv-import/confirm',[\App\Http\Controllers\RaWholesaleCsvImportController::class,'confirm'])->name('ra.wholesale.csv.confirm');
});
