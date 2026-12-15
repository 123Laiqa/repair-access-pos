<?php

use App\Http\Controllers\RaTillDiscountsController as C;
use Illuminate\Support\Facades\Route;

// Competitor gaps batch 4 (15 Dec 2026). Behind RA_TILL_DISCOUNTS, off by default.
Route::middleware('auth')->group(function () {
    Route::get('/pos/discounts', [C::class, 'index'])->name('ra.discounts');
    Route::post('/pos/discounts/limits', [C::class, 'limits'])->name('ra.discounts.limits');
    Route::post('/pos/discounts/promos', [C::class, 'promo'])->name('ra.discounts.promo');
    Route::post('/pos/discounts/promos/{promo}/toggle', [C::class, 'toggle'])->whereNumber('promo')->name('ra.discounts.toggle');
});
