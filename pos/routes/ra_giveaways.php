<?php

use App\Http\Controllers\RaGiveawaysController as C;
use Illuminate\Support\Facades\Route;

// Giveaways under Discounts and promo codes (17 Dec brief, item 10). Behind RA_GIVEAWAYS, off by default.
Route::middleware('auth')->prefix('/pos/discounts/giveaways')->group(function () {
    Route::get('/', [C::class, 'index'])->name('ra.giveaways');
    Route::post('/', [C::class, 'store'])->middleware('throttle:20,1')->name('ra.giveaways.store');
    Route::get('/{giveaway}', [C::class, 'show'])->whereNumber('giveaway')->name('ra.giveaways.show');
    Route::post('/{giveaway}', [C::class, 'update'])->whereNumber('giveaway')->middleware('throttle:30,1')->name('ra.giveaways.update');
    Route::post('/{giveaway}/open', [C::class, 'open'])->whereNumber('giveaway')->name('ra.giveaways.open');
    Route::post('/{giveaway}/close', [C::class, 'close'])->whereNumber('giveaway')->name('ra.giveaways.close');
    Route::post('/{giveaway}/draw', [C::class, 'draw'])->whereNumber('giveaway')->middleware('throttle:10,1')->name('ra.giveaways.draw');
    Route::post('/{giveaway}/clear-entries', [C::class, 'clearEntries'])->whereNumber('giveaway')->name('ra.giveaways.clear');
});

// Public entry page: free, private entry. The address carries a random token, never a shop or entrant detail.
Route::get('/giveaway/{token}', [C::class, 'publicPage'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:60,1')->name('ra.giveaways.public');
Route::post('/giveaway/{token}', [C::class, 'enter'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:10,1')->name('ra.giveaways.enter');
