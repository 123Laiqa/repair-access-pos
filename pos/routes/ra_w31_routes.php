<?php
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/supplier/price-tiers',[\App\Http\Controllers\RaWholesaleTierPricingController::class,'supplierIndex'])->name('ra.wholesale.tiers.supplier');
 \Illuminate\Support\Facades\Route::post('/pos/wholesale/supplier/price-tiers',[\App\Http\Controllers\RaWholesaleTierPricingController::class,'submit'])->name('ra.wholesale.tiers.submit');
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/price-tiers',[\App\Http\Controllers\RaWholesaleTierPricingController::class,'buyer'])->name('ra.wholesale.tiers.buyer');
 \Illuminate\Support\Facades\Route::get('/admin/wholesale/price-tiers',[\App\Http\Controllers\RaWholesaleTierPricingController::class,'review'])->name('ra.wholesale.tiers.review');
 \Illuminate\Support\Facades\Route::post('/admin/wholesale/price-tiers/{id}/decision',[\App\Http\Controllers\RaWholesaleTierPricingController::class,'decide'])->whereNumber('id')->name('ra.wholesale.tiers.decide');
});
