<?php
// W77: GET can be used in production; POST checks exact isolated staging root at runtime.
\Illuminate\Support\Facades\Route::middleware('auth')->group(function () {
    \Illuminate\Support\Facades\Route::get('/pos/financial/clean-void/{id}', [\App\Http\Controllers\RaW77CleanVoidController::class,'show'])->whereNumber('id')->name('ra.financial.clean-void');
    \Illuminate\Support\Facades\Route::post('/pos/financial/clean-void/{id}/request', [\App\Http\Controllers\RaW77CleanVoidController::class,'request'])->whereNumber('id')->name('ra.financial.clean-void.request');
});
