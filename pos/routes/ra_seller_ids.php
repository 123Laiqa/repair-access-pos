<?php

use App\Http\Controllers\RaSellerIdsController as C;
use Illuminate\Support\Facades\Route;

// Seller ID and photo on a device the shop bought. Every address answers 404 for a shop not named in RA_SELLER_ID_SHOPS.
Route::middleware('auth')->prefix('pos/bought-devices')->controller(C::class)->name('ra.seller-id')->group(function () {
    Route::get('/seller-id-settings', 'settings')->name('.settings');
    Route::post('/seller-id-settings', 'saveSettings')->middleware('throttle:20,1,ra-seller-set')->name('.settings.save');
    Route::get('/{intake}/seller', 'page')->whereNumber('intake');
    Route::get('/{intake}/seller/state', 'state')->whereNumber('intake')->middleware('throttle:90,1,ra-seller-state')->name('.state');
    Route::post('/{intake}/seller/told', 'told')->whereNumber('intake')->middleware('throttle:30,1,ra-seller-told')->name('.told');
    Route::post('/{intake}/seller/link', 'link')->whereNumber('intake')->middleware('throttle:20,1,ra-seller-link')->name('.link');
    Route::post('/{intake}/seller/{kind}', 'put')->whereNumber('intake')->whereIn('kind', ['id', 'person'])->middleware('throttle:30,1,ra-seller-put')->name('.put');
    Route::get('/{intake}/seller/{kind}', 'open')->whereNumber('intake')->whereIn('kind', ['id', 'person', 'signature'])->middleware('throttle:60,1,ra-seller-open')->name('.open');
    Route::delete('/{intake}/seller', 'delete')->whereNumber('intake')->middleware('throttle:20,1,ra-seller-del')->name('.delete');
});

// The same for a trade-in of phones.
Route::middleware('auth')->prefix('pos/phones/trade-ins')->controller(C::class)->name('ra.seller-phones')->group(function () {
    Route::get('/{intake}/seller', 'page')->whereNumber('intake');
    Route::get('/{intake}/seller/state', 'state')->whereNumber('intake')->middleware('throttle:90,1,ra-seller-state')->name('.state');
    Route::post('/{intake}/seller/told', 'told')->whereNumber('intake')->middleware('throttle:30,1,ra-seller-told')->name('.told');
    Route::post('/{intake}/seller/link', 'link')->whereNumber('intake')->middleware('throttle:20,1,ra-seller-link')->name('.link');
    Route::post('/{intake}/seller/{kind}', 'put')->whereNumber('intake')->whereIn('kind', ['id', 'back', 'person'])->middleware('throttle:30,1,ra-seller-put')->name('.put');
    Route::get('/{intake}/seller/{kind}', 'open')->whereNumber('intake')->whereIn('kind', ['id', 'back', 'person', 'signature'])->middleware('throttle:60,1,ra-seller-open')->name('.open');
    Route::delete('/{intake}/seller', 'delete')->whereNumber('intake')->middleware('throttle:20,1,ra-seller-del')->name('.delete');
});

// While a trade-in is being typed, before Confirm. The pictures join it when it is confirmed, or go after a day.
Route::middleware('auth')->prefix('pos/phones/trade-ins/new')->controller(C::class)->name('ra.seller-new')->group(function () {
    Route::get('/{intake}/seller/state', 'state')->whereUuid('intake')->middleware('throttle:90,1,ra-seller-state')->name('.state');
    Route::post('/{intake}/seller/told', 'told')->whereUuid('intake')->middleware('throttle:30,1,ra-seller-told')->name('.told');
    Route::post('/{intake}/seller/link', 'link')->whereUuid('intake')->middleware('throttle:20,1,ra-seller-link')->name('.link');
    Route::post('/{intake}/seller/{kind}', 'put')->whereUuid('intake')->whereIn('kind', ['id', 'back', 'person'])->middleware('throttle:30,1,ra-seller-put')->name('.put');
});

// The phone's page, opened from the square code. No sign-in: the link works for 15 minutes, can only add, and never shows a picture.
Route::prefix('pos/seller-photo/{secret}')->where(['secret' => '[A-Za-z0-9]{40}'])->controller(C::class)->name('ra.seller-phone')->group(function () {
    Route::get('/', 'phone')->middleware('throttle:30,1,ra-seller-phone');
    Route::post('/told', 'phoneTold')->middleware('throttle:20,1,ra-seller-phone-told')->name('.told');
    Route::post('/{kind}', 'phonePut')->whereIn('kind', ['id', 'back', 'person'])->middleware('throttle:20,1,ra-seller-phone-put')->name('.put');
});
