<?php

use App\Http\Controllers\{RaTradeSiteController, RaTradeSitePosController};
use Illuminate\Support\Facades\Route;

// A shop's own trade website. These only answer on the shop's website address (RaDedicatedStorefront).
Route::prefix('trade')->controller(RaTradeSiteController::class)->group(function () {
    Route::get('/', 'page');
    Route::get('/assets/{name}', 'asset')->where('name', '[a-z0-9_-]+\.[a-z0-9]+');
    Route::get('/state', 'state')->middleware('throttle:120,1,trade-site-state');
    Route::get('/owner', 'owner')->middleware('throttle:20,1,trade-site-owner');
    Route::get('/order/{id}/invoice', 'invoice')->whereNumber('id')->middleware('throttle:30,1,trade-site-file');
    Route::get('/order/{id}/phones.csv', 'imeis')->whereNumber('id')->middleware('throttle:30,1,trade-site-file');
    Route::middleware('throttle:90,1,trade-site')->group(function () {
        Route::post('/apply', 'apply');
        Route::post('/sign-in', 'signIn');
        Route::post('/sign-out', 'signOut');
        Route::post('/password', 'password');
        Route::post('/hold', 'hold');
        Route::post('/order', 'order');
        Route::post('/order/{id}/received', 'received')->whereNumber('id');
        Route::post('/order/{id}/cancel', 'cancel')->whereNumber('id');
        Route::post('/setting', 'setting');
        Route::post('/price', 'price');
        Route::post('/logo', 'logo');
        Route::post('/live', 'live');
    });
});

Route::middleware('auth')->prefix('pos/phones/trade-website')->controller(RaTradeSitePosController::class)->group(function () {
    Route::get('/', 'index')->name('ra.phones.trade-website');
    Route::get('/open', 'open')->middleware('throttle:20,1,trade-site-open')->name('ra.phones.trade-website.open');
    Route::post('/shop/{id}', 'buyer')->whereNumber('id')->middleware('throttle:60,1,ra-phones-save')->name('ra.phones.trade-website.shop');
    Route::post('/order/{id}', 'order')->whereNumber('id')->middleware('throttle:60,1,ra-phones-save')->name('ra.phones.trade-website.order');
});
