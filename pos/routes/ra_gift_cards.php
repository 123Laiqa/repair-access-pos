<?php

use App\Http\Controllers\RaGiftCardsController as C;
use Illuminate\Support\Facades\Route;

// Reloadable gift cards. Gated per shop by the gift-cards switch (off by default).
Route::middleware(['auth', 'throttle:60,1'])->prefix('pos/gift-cards')->name('ra.gift-cards.')->group(function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::post('/', [C::class, 'issue'])->name('issue');
    Route::get('/lookup', [C::class, 'lookup'])->middleware('throttle:20,1')->name('lookup');
    Route::get('/{id}', [C::class, 'show'])->whereNumber('id')->name('show');
    Route::post('/{id}/reload', [C::class, 'reload'])->whereNumber('id')->name('reload');
    Route::post('/{id}/void', [C::class, 'void'])->whereNumber('id')->name('void');
});
