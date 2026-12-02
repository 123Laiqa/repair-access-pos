<?php
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
    \Illuminate\Support\Facades\Route::get('/pos/wholesale/supplier/images',[\App\Http\Controllers\RaWholesaleProductImagesController::class,'index'])->name('ra.wholesale.images.supplier');
    \Illuminate\Support\Facades\Route::post('/pos/wholesale/supplier/images/{id}',[\App\Http\Controllers\RaWholesaleProductImagesController::class,'submit'])->whereNumber('id')->name('ra.wholesale.images.submit');
    \Illuminate\Support\Facades\Route::get('/admin/wholesale/image-reviews',[\App\Http\Controllers\RaWholesaleProductImagesController::class,'review'])->name('ra.wholesale.images.review');
    \Illuminate\Support\Facades\Route::post('/admin/wholesale/image-reviews/{id}',[\App\Http\Controllers\RaWholesaleProductImagesController::class,'decide'])->whereNumber('id')->name('ra.wholesale.images.decide');
    \Illuminate\Support\Facades\Route::get('/wholesale/verified-image/{id}',[\App\Http\Controllers\RaWholesaleProductImagesController::class,'image'])->whereNumber('id')->name('ra.wholesale.images.file');
});
