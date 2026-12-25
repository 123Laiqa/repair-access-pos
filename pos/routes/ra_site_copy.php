<?php

use App\Http\Controllers\RaSiteCopyController as C;
use Illuminate\Support\Facades\Route;

// The shop's old website against the POS, before a new theme goes live. 404 for shops not in RA_SITE_COPY_SHOPS.
Route::middleware('auth')->prefix('pos/website/old-website')->controller(C::class)->group(function () {
    Route::get('/', 'index')->middleware('throttle:60,1,ra-sc')->name('ra.site-copy');
    Route::post('/read', 'start')->middleware('throttle:6,10,ra-sc-read')->name('ra.site-copy.read');
    Route::post('/step', 'step')->middleware('throttle:60,1,ra-sc-step')->name('ra.site-copy.step');
    Route::post('/save', 'save')->middleware('throttle:20,1,ra-sc-save')->name('ra.site-copy.save');
    Route::post('/skip', 'skip')->middleware('throttle:20,1,ra-sc-save')->name('ra.site-copy.skip');
    Route::post('/undo', 'undo')->middleware('throttle:20,1,ra-sc-save')->name('ra.site-copy.undo');
});
