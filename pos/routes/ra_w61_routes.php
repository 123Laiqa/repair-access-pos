<?php
\Illuminate\Support\Facades\Route::middleware('auth')->group(function () {
    \Illuminate\Support\Facades\Route::get('/pos/wholesale/supplier/listing-visibility', [\App\Http\Controllers\RaWholesaleListingVisibilityController::class,'index'])->name('ra.wholesale.visibility.index');
    \Illuminate\Support\Facades\Route::post('/pos/wholesale/supplier/listing-visibility/{id}', [\App\Http\Controllers\RaWholesaleListingVisibilityController::class,'change'])->whereNumber('id')->name('ra.wholesale.visibility.change');
});
