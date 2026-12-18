<?php

use App\Http\Controllers\RaMarketplaceController as M;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('/pos/marketplaces')->group(function () {
    Route::get('/', [M::class, 'index'])->name('ra.marketplaces');
    Route::get('/{platform}', [M::class, 'show'])->whereAlpha('platform')->name('ra.marketplaces.show');
    Route::post('/{platform}/connect', [M::class, 'connect'])->whereAlpha('platform')->middleware('throttle:10,1')->name('ra.marketplaces.connect');
    Route::get('/{platform}/authorize', [M::class, 'authorize'])->whereIn('platform', ['ebay', 'amazon'])->middleware('throttle:10,1')->name('ra.marketplaces.authorize');
    Route::get('/{platform}/callback', [M::class, 'callback'])->whereIn('platform', ['ebay', 'amazon'])->middleware('throttle:10,1')->name('ra.marketplaces.callback');
    Route::post('/{platform}/disconnect', [M::class, 'disconnect'])->whereAlpha('platform')->name('ra.marketplaces.disconnect');
    Route::post('/{platform}/sync', [M::class, 'sync'])->whereAlpha('platform')->middleware('throttle:6,1')->name('ra.marketplaces.sync');
    Route::post('/{platform}/listings/{id}/link', [M::class, 'link'])->whereAlpha('platform')->whereNumber('id')->name('ra.marketplaces.link');
    Route::post('/{platform}/listings', [M::class, 'createListings'])->whereAlpha('platform')->middleware('throttle:20,1')->name('ra.marketplaces.listings.create');
    Route::post('/{platform}/orders/{id}/accept', [M::class, 'accept'])->whereAlpha('platform')->whereNumber('id')->name('ra.marketplaces.accept');
    Route::post('/{platform}/orders/{id}/ship', [M::class, 'ship'])->whereAlpha('platform')->whereNumber('id')->name('ra.marketplaces.ship');
    Route::post('/{platform}/reply', [M::class, 'reply'])->whereAlpha('platform')->middleware('throttle:30,1')->name('ra.marketplaces.reply');
});
