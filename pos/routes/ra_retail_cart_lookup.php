<?php

use App\Http\Controllers\RaRetailCartLookupController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:120,1,retail-cart-lookup'])->group(function () {
    Route::get('/pos/checkout/lookup', RaRetailCartLookupController::class)->name('ra.checkout.lookup');
});
