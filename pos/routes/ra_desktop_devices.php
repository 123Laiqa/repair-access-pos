<?php

use App\Http\Controllers\RaDesktopDeviceApiController as Api;
use App\Http\Controllers\RaDesktopDevicesController as C;
use Illuminate\Support\Facades\Route;

// Desktop POS devices (Q-DSK-2/3). Both groups answer 404 unless RA_DESKTOP_DEVICES_ENABLED is on.
Route::middleware(['auth', 'throttle:60,1'])->prefix('pos/devices')->name('ra.devices.')->group(function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::get('/windows-app', [C::class, 'windows'])->middleware('throttle:10,1,ra-windows-app')->name('windows');
    Route::post('/approve', [C::class, 'approve'])->middleware('throttle:10,1')->name('approve');
    Route::post('/settings', [C::class, 'settings'])->name('settings');
    Route::post('/{id}/revoke', [C::class, 'revoke'])->whereNumber('id')->name('revoke');
    Route::post('/outbox/{id}/review', [C::class, 'review'])->whereNumber('id')->name('review');
    Route::post('/pins/{user}/clear', [\App\Http\Controllers\RaTillPinController::class, 'clear'])->whereNumber('user')->name('pin_clear');
});

// The file behind that link: no sign-in on this address, the signature lasts ten minutes.
Route::get('/pos/devices/windows-app/file', [C::class, 'windowsFile'])->middleware(['signed:relative', 'throttle:20,1'])->name('ra.devices.windows_file');

// Q-DSK-4: every member of staff sets their own offline till PIN while online.
Route::middleware(['auth', 'throttle:20,1'])->group(function () {
    Route::get('/account/till-pin', [\App\Http\Controllers\RaTillPinController::class, 'edit'])->name('ra.till_pin.edit');
    Route::post('/account/till-pin', [\App\Http\Controllers\RaTillPinController::class, 'update'])->middleware('throttle:10,1,ra-till-pin')->name('ra.till_pin.update');
});

// The till: no session, bearer device credential. CSRF-exempt (stateless).
Route::prefix('api/v1/desktop')->name('ra.desktop-device.')->group(function () {
    Route::post('/enrol', [Api::class, 'enrol'])->middleware('throttle:10,1')->name('enrol');
    Route::post('/enrol/claim', [Api::class, 'claim'])->middleware('throttle:30,1')->name('claim');
    Route::get('/session', [Api::class, 'session'])->middleware('throttle:120,1')->name('session');
    Route::get('/catalogue', [Api::class, 'catalogue'])->middleware('throttle:30,1')->name('catalogue');
    // Eva and screen help on this computer (404 unless RA_COMPUTER_SHOPS names the shop), and the app updating itself.
    Route::get('/computer', [Api::class, 'computer'])->middleware('throttle:240,1,ra-app-computer')->name('computer');
    Route::post('/computer/log', [Api::class, 'computerLog'])->middleware('throttle:60,1,ra-app-log')->name('computer.log');
    // Screen help: Allow, one picture a second, and the end.
    Route::post('/help/{uid}/allow', [Api::class, 'helpAllow'])->whereUuid('uid')->middleware('throttle:10,1,ra-app-help-allow')->name('help.allow');
    Route::post('/help/{uid}/picture', [Api::class, 'helpPicture'])->whereUuid('uid')->middleware('throttle:300,1,ra-app-help')->name('help.picture');
    Route::post('/help/{uid}/end', [Api::class, 'helpEnd'])->whereUuid('uid')->middleware('throttle:60,1,ra-app-help-end')->name('help.end');
    Route::get('/update', [Api::class, 'update'])->middleware('throttle:30,1,ra-app-update')->name('update');
    Route::post('/sync', [Api::class, 'sync'])->middleware('throttle:60,1')->name('sync');
});
