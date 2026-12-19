<?php

use App\Http\Controllers\RaGoogleDriveController as C;
use Illuminate\Support\Facades\Route;

// Google Drive and Sheets connector (19 Dec). Behind RA_GOOGLE_DRIVE, off by default; every route 404s while off.
Route::middleware('auth')->prefix('pos/google-drive')->controller(C::class)->name('ra.google-drive')->group(function () {
    Route::get('/', 'index');
    Route::post('/connect', 'connect')->middleware('throttle:10,1,ra-google-drive')->name('.connect');
    Route::get('/callback', 'callback')->middleware('throttle:10,1,ra-google-drive')->name('.callback');
    Route::post('/sync', 'sync')->middleware('throttle:10,1,ra-google-drive-sync')->name('.sync');
    Route::post('/refresh', 'refresh')->middleware('throttle:5,1,ra-google-drive-sync')->name('.refresh');
    Route::post('/changes/{id}', 'decide')->whereNumber('id')->name('.decide');
    Route::post('/disconnect', 'disconnect')->name('.disconnect');
});
