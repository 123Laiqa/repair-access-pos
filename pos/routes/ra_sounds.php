<?php

use App\Http\Controllers\RaSoundAlertsController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->controller(RaSoundAlertsController::class)->group(function () {
    Route::get('/pos/sounds/feed', 'feed')->middleware('throttle:30,1,ra-sounds')->name('ra.sounds.feed');
    Route::get('/pos/account/sounds', 'mine')->name('ra.sounds.mine');
    Route::post('/pos/account/sounds', 'saveMine')->name('ra.sounds.mine.save');
    Route::get('/pos/settings/sounds', 'shop')->name('ra.sounds.shop');
    Route::post('/pos/settings/sounds', 'saveShop')->name('ra.sounds.shop.save');
});
