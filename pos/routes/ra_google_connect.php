<?php

use App\Http\Controllers\RaGoogleConnectController as C;
use Illuminate\Support\Facades\Route;

// Connect with Google (22 Dec). Behind RA_GOOGLE_CONNECT, off by default; every route 404s while off.
// Google returns to the staff address's /pos/google-drive/callback (already registered in Google Cloud), which hands over to central().
Route::middleware('auth')->prefix('pos/google')->controller(C::class)->name('ra.google-connect')->group(function () {
    Route::get('/', 'index');
    Route::post('/connect/{service}', 'start')->whereIn('service', \App\Services\RaGoogleConnect::SERVICES)->middleware('throttle:10,1,ra-google-connect')->name('.start');
    Route::get('/return', 'finish')->middleware('throttle:10,1,ra-google-connect')->name('.return');
    Route::post('/ads-agency/withdraw', 'withdrawAgency')->name('.ads-agency.withdraw');
    Route::post('/ads-account', 'chooseAds')->middleware('throttle:10,1,ra-google-connect')->name('.ads-account');
});
