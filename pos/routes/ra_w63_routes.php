<?php
\Illuminate\Support\Facades\Route::middleware('auth')->group(function () {
    \Illuminate\Support\Facades\Route::get('/pos/wholesale/marketplace', [\App\Http\Controllers\RaWholesaleMarketplaceHomeController::class,'index'])->name('ra.wholesale.marketplace.home');
});
