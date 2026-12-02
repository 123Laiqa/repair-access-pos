<?php
use Illuminate\Support\Facades\Route;
Route::middleware('auth')->group(function(){
 Route::get('/pos/repairs/{id}/receipt-review',[\App\Http\Controllers\RaW95RepairReceiptReviewController::class,'show'])->whereNumber('id')->name('ra.w95.receipt_review.show');
 Route::post('/pos/repairs/{id}/receipt-review/authorize-charge',[\App\Http\Controllers\RaW95RepairReceiptReviewController::class,'authorizeCharge'])->whereNumber('id')->name('ra.w95.receipt_review.authorize_charge');
 Route::post('/pos/repairs/{id}/receipt-review/record',[\App\Http\Controllers\RaW95RepairReceiptReviewController::class,'record'])->whereNumber('id')->name('ra.w95.receipt_review.record');
 Route::post('/pos/repairs/{id}/receipt-review/{entry}/review',[\App\Http\Controllers\RaW95RepairReceiptReviewController::class,'review'])->whereNumber('id')->whereNumber('entry')->name('ra.w95.receipt_review.review');
});
