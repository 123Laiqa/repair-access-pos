<?php

use App\Http\Controllers\RaGoogleDriveController as C;
use Illuminate\Support\Facades\Route;

// Google Drive and Sheets connector (19 Dec). Behind RA_GOOGLE_DRIVE, off by default; every route 404s while off.
Route::middleware('auth')->prefix('pos/google-drive')->controller(C::class)->name('ra.google-drive')->group(function () {
    Route::get('/', 'index');
    Route::post('/connect', 'connect')->middleware('throttle:10,1,ra-google-drive')->name('.connect');
    // Also the one return address for Connect with Google, for every shop: the controller asks for sign-in itself when needed.
    Route::get('/callback', 'callback')->withoutMiddleware('auth')->middleware('throttle:60,1,ra-google-callback')->name('.callback');
    Route::post('/sync', 'sync')->middleware('throttle:10,1,ra-google-drive-sync')->name('.sync');
    Route::post('/refresh', 'refresh')->middleware('throttle:5,1,ra-google-drive-sync')->name('.refresh');
    Route::post('/changes/{id}', 'decide')->whereNumber('id')->name('.decide');
    Route::post('/disconnect', 'disconnect')->name('.disconnect');
    Route::get('/picker-token', 'pickerToken')->middleware('throttle:20,1,ra-google-drive-picker')->name('.picker');
    Route::post('/photos', 'importPhotos')->middleware('throttle:10,1,ra-google-drive-photos')->name('.photos');
});

// Super Admin: the Repair Access Google account that owns every shop's report sheets (shared with each shop as view only).
Route::middleware('auth')->prefix('admin/google-drive')->controller(C::class)->name('ra.admin.google-drive')->group(function () {
    Route::get('/', 'admin');
    Route::post('/connect', 'adminConnect')->name('.connect');
    Route::get('/callback', 'adminCallback')->middleware('throttle:10,1,ra-google-drive')->name('.callback');
    Route::post('/disconnect', 'adminDisconnect')->name('.disconnect');
});

// Product photos on ImageKit (19 Dec). Behind RA_IMAGE_STORAGE and the ImageKit keys in Super Admin.
Route::middleware('auth')->prefix('pos/product-photos')->controller(\App\Http\Controllers\RaProductPhotosController::class)->name('ra.product-photos')->group(function () {
    Route::get('/{product}', 'show')->whereNumber('product');
    Route::post('/{product}', 'store')->whereNumber('product')->middleware('throttle:30,1,ra-product-photos')->name('.store');
    Route::post('/{product}/{image}/delete', 'destroy')->whereNumber('product')->whereNumber('image')->name('.delete');
});
Route::middleware('auth')->prefix('admin/image-storage')->controller(\App\Http\Controllers\RaProductPhotosController::class)->name('ra.admin.image-storage')->group(function () {
    Route::get('/', 'admin');
    Route::post('/', 'saveSettings')->name('.save');
});
