<?php
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/cart',[\App\Http\Controllers\RaWholesaleCartController::class,'index'])->name('ra.wholesale.cart.index');
 \Illuminate\Support\Facades\Route::post('/pos/wholesale/cart/line',[\App\Http\Controllers\RaWholesaleCartController::class,'add'])->name('ra.wholesale.cart.add');
 \Illuminate\Support\Facades\Route::post('/pos/wholesale/cart/line/{product}/remove',[\App\Http\Controllers\RaWholesaleCartController::class,'remove'])->whereNumber('product')->name('ra.wholesale.cart.remove');
 \Illuminate\Support\Facades\Route::post('/pos/wholesale/cart/submit',[\App\Http\Controllers\RaWholesaleCartController::class,'submit'])->name('ra.wholesale.cart.submit');
});
