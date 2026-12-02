<?php
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/reviews',[\App\Http\Controllers\RaWholesaleReviewController::class,'buyerIndex'])->name('ra.wholesale.reviews.buyer');
 \Illuminate\Support\Facades\Route::post('/pos/wholesale/reviews/{id}',[\App\Http\Controllers\RaWholesaleReviewController::class,'submit'])->whereNumber('id')->name('ra.wholesale.reviews.submit');
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/supplier/reviews',[\App\Http\Controllers\RaWholesaleReviewController::class,'supplierIndex'])->name('ra.wholesale.reviews.supplier');
 \Illuminate\Support\Facades\Route::get('/admin/wholesale/reviews',[\App\Http\Controllers\RaWholesaleReviewController::class,'adminIndex'])->name('ra.wholesale.reviews.admin');
 \Illuminate\Support\Facades\Route::post('/admin/wholesale/reviews/{id}',[\App\Http\Controllers\RaWholesaleReviewController::class,'moderate'])->whereNumber('id')->name('ra.wholesale.reviews.moderate');
});
