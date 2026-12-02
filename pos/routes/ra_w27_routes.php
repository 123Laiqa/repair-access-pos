<?php
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/supplier/products',[\App\Http\Controllers\RaWholesaleCatalogueController::class,'supplier'])->name('ra.wholesale.catalogue.supplier');
 \Illuminate\Support\Facades\Route::post('/pos/wholesale/supplier/products',[\App\Http\Controllers\RaWholesaleCatalogueController::class,'store'])->name('ra.wholesale.catalogue.store');
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/catalogue',[\App\Http\Controllers\RaWholesaleCatalogueController::class,'browse'])->name('ra.wholesale.catalogue.browse');
 \Illuminate\Support\Facades\Route::get('/admin/wholesale/products',[\App\Http\Controllers\RaWholesaleCatalogueController::class,'review'])->name('ra.wholesale.catalogue.review');
 \Illuminate\Support\Facades\Route::post('/admin/wholesale/products/{id}/decision',[\App\Http\Controllers\RaWholesaleCatalogueController::class,'decide'])->whereNumber('id')->name('ra.wholesale.catalogue.decide');
});
