<?php

use App\Http\Controllers\RaLiveSupportController as L;
use Illuminate\Support\Facades\Route;

// Q-SUP-2 phase 1: "Share POS only". Off unless RA_LIVE_SUPPORT_ENABLED is set.
Route::middleware('auth')->controller(L::class)->group(function () {
    Route::get('/pos/live-help', 'show')->name('ra.live_support');
    Route::post('/pos/live-help', 'start')->middleware('throttle:10,1,ra-live-support-start')->name('ra.live_support.start');
    Route::post('/pos/live-help/{id}/stop', 'stop')->whereNumber('id')->name('ra.live_support.stop');
    Route::post('/pos/live-help/{id}/frame', 'frame')->whereNumber('id')->middleware('throttle:120,1,ra-live-support-frame')->name('ra.live_support.frame');

    Route::get('/admin/live-support', 'adminIndex')->name('ra.admin.live_support');
    Route::post('/admin/live-support/join', 'join')->middleware('throttle:10,1,ra-live-support-join')->name('ra.admin.live_support.join');
    Route::get('/admin/live-support/{id}', 'view')->whereNumber('id')->name('ra.admin.live_support.view');
    Route::get('/admin/live-support/{id}/frame', 'viewFrame')->whereNumber('id')->middleware('throttle:120,1,ra-live-support-view')->name('ra.admin.live_support.frame');
    Route::post('/admin/live-support/{id}/end', 'adminEnd')->whereNumber('id')->name('ra.admin.live_support.end');
});
