<?php

use App\Http\Controllers\ShopRepairQuotationController as Quotations;
use App\Http\Middleware\ResolveRegisteredStorefrontDomain;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->prefix('pos/catalog-manager/repair-quotations')->name('ra.shop-quotes.')->group(function () {
    Route::get('/', [Quotations::class, 'manage'])->name('manage');
    Route::post('/preview', [Quotations::class, 'preview'])->name('preview');
    Route::post('/apply', [Quotations::class, 'apply'])->name('apply');
    Route::post('/offers', [Quotations::class, 'addOffer'])->name('add');
    Route::delete('/offers/{id}', [Quotations::class, 'removeOffer'])->whereNumber('id')->name('remove');
    Route::patch('/offers/{id}', [Quotations::class, 'offerVisibility'])->whereNumber('id')->name('offer');
    Route::patch('/models/{id}', [Quotations::class, 'modelVisibility'])->whereNumber('id')->name('model');
});
Route::middleware([ResolveRegisteredStorefrontDomain::class])
    ->prefix('storefront/account/repair-quotations')->name('storefront.repair-quotes.')->group(function () {
        Route::get('/', [Quotations::class, 'catalogue'])->name('catalogue');
        Route::post('/', [Quotations::class, 'receive'])->middleware('throttle:10,1')->name('send');
    });
