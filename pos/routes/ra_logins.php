<?php

use App\Http\Controllers\RaLoginsController;
use Illuminate\Support\Facades\Route;

// Logins (RA_LOGINS_SHOPS, off by default): the owner's saved website sign-ins.
Route::middleware(['auth', 'throttle:90,1,ra-logins'])->prefix('/pos/logins')->controller(RaLoginsController::class)->group(function () {
    Route::get('/', 'index')->name('ra.logins');
    Route::post('/question', 'question')->name('ra.logins.question');
    Route::post('/set-up', 'setUp')->name('ra.logins.set-up');
    Route::post('/open', 'open')->name('ra.logins.open');
    Route::post('/save', 'save')->name('ra.logins.save');
    Route::post('/recover', 'recover')->name('ra.logins.recover');
    Route::post('/devices', 'addDevice')->name('ra.logins.devices');
    Route::post('/recovery-code', 'newRecovery')->name('ra.logins.recovery-code');
    Route::post('/devices/{id}/remove', 'removeDevice')->whereNumber('id')->name('ra.logins.devices.remove');
    Route::post('/start-again', 'startAgain')->name('ra.logins.start-again');
    Route::post('/{uid}/delete', 'delete')->whereUuid('uid')->name('ra.logins.delete');
});
