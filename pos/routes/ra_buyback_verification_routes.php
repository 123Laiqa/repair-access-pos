<?php
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function () {
 \Illuminate\Support\Facades\Route::get('/pos/catalog/buy-intakes/review', [\App\Http\Controllers\RaBuybackVerificationController::class,'index'])->name('ra.buyback.review');
 \Illuminate\Support\Facades\Route::post('/pos/catalog/buy-intakes/{id}/release', [\App\Http\Controllers\RaBuybackVerificationController::class,'release'])->whereNumber('id')->name('ra.buyback.release');
});
