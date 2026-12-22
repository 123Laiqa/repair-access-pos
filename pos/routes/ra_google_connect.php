<?php

use App\Http\Controllers\RaGoogleConnectController as C;
use Illuminate\Support\Facades\Route;

// Connect with Google (22 Dec). Behind RA_GOOGLE_CONNECT, off by default; every route 404s while off.
// The callback is the single address registered in Google Cloud. It runs without a session on purpose.
Route::get('/pos/google/callback', [C::class, 'central'])->withoutMiddleware('web')->middleware('throttle:60,1,ra-google-central')->name('ra.google-connect.callback');
Route::middleware('auth')->prefix('pos/google')->controller(C::class)->name('ra.google-connect')->group(function () {
    Route::get('/', 'index');
    Route::post('/connect/{service}', 'start')->whereIn('service', \App\Services\RaGoogleConnect::SERVICES)->middleware('throttle:10,1,ra-google-connect')->name('.start');
    Route::get('/return', 'finish')->middleware('throttle:10,1,ra-google-connect')->name('.return');
    Route::post('/ads-account', 'chooseAds')->middleware('throttle:10,1,ra-google-connect')->name('.ads-account');
});
