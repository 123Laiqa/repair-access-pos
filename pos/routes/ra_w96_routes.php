<?php
use Illuminate\Support\Facades\Route;
Route::middleware('auth')->group(function(){
 Route::get('/pos/repairs/{id}/receipt-reversals',[\App\Http\Controllers\RaW96RepairReceiptReversalController::class,'show'])->whereNumber('id')->name('ra.w96.reversals.show');
 Route::post('/pos/repairs/{id}/receipt-reversals/request',[\App\Http\Controllers\RaW96RepairReceiptReversalController::class,'requestReversal'])->whereNumber('id')->name('ra.w96.reversals.request');
 Route::post('/pos/repairs/{id}/receipt-reversals/{entry}/review',[\App\Http\Controllers\RaW96RepairReceiptReversalController::class,'review'])->whereNumber('id')->whereNumber('entry')->name('ra.w96.reversals.review');
});
