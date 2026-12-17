<?php

use App\Http\Controllers\RaTillDiscountsController as C;
use Illuminate\Support\Facades\Route;

// Competitor gaps batch 4 (15 Dec 2026). Behind RA_TILL_DISCOUNTS, off by default.
Route::middleware('auth')->group(function () {
    Route::get('/pos/discounts', [C::class, 'index'])->name('ra.discounts');
    Route::post('/pos/discounts/limits', [C::class, 'limits'])->name('ra.discounts.limits');
    Route::post('/pos/discounts/promos', [C::class, 'promo'])->name('ra.discounts.promo');
    Route::post('/pos/discounts/promos/{promo}/toggle', [C::class, 'toggle'])->whereNumber('promo')->name('ra.discounts.toggle');
    // Batch 6: multibuy offers, behind RA_MULTIBUY.
    Route::post('/pos/discounts/offers', [C::class, 'offer'])->name('ra.discounts.offer');
    // 16 Dec 2026: amount due at the till, including multibuy offers and any discount, before the sale is recorded.
    Route::post('/pos/checkout/amount-due', [C::class, 'quote'])->middleware('throttle:240,1')->name('ra.checkout.amount_due');
    Route::post('/pos/discounts/offers/{offer}/toggle', [C::class, 'toggleOffer'])->whereNumber('offer')->name('ra.discounts.offer.toggle');
});
