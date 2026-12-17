<?php

use App\Http\Controllers\RaNotificationPanelController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->controller(RaNotificationPanelController::class)->group(function () {
    Route::get('/pos/notifications/settings', 'settings')->name('ra.notifications.settings');
    Route::post('/pos/notifications/settings', 'saveSettings')->name('ra.notifications.settings.save');
    Route::post('/pos/notifications/read-all', 'readAll')->middleware('throttle:30,1')->name('ra.notifications.read-all');
    Route::get('/pos/notifications/{id}', 'open')->whereNumber('id')->name('ra.notifications.open');
});
