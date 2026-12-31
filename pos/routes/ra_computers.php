<?php

use App\Http\Controllers\RaComputerHelpController as H;
use App\Http\Controllers\RaComputersController as C;
use Illuminate\Support\Facades\Route;

// Eva and screen help on a shop's own computer. The shop pages answer 404 unless RA_COMPUTER_SHOPS names the shop.
Route::middleware(['auth', 'throttle:60,1,ra-computer'])->controller(C::class)->group(function () {
    Route::get('/pos/this-computer/{id}', 'show')->whereNumber('id')->name('ra.computer');
    Route::post('/pos/this-computer/{id}', 'save')->whereNumber('id')->name('ra.computer.save');
    Route::post('/pos/this-computer/{id}/sites', 'addSite')->whereNumber('id')->name('ra.computer.site');
    Route::delete('/pos/this-computer/{id}/sites', 'dropSite')->whereNumber('id')->name('ra.computer.site.drop');
    Route::get('/pos/this-computer/{id}/record', 'record')->whereNumber('id')->name('ra.computer.record');
    Route::post('/pos/this-computer/{id}/help', 'helpAsk')->whereNumber('id')->name('ra.computer.help');
    Route::post('/pos/this-computer/{id}/help/switch', 'helpSwitch')->whereNumber('id')->name('ra.computer.help.switch');
    Route::get('/pos/this-computer/{id}/help/{uid}/who', 'helpWho')->whereNumber('id')->whereUuid('uid')->name('ra.computer.help.who');
    Route::get('/admin/computers', 'all')->name('ra.admin.computers');
    Route::post('/admin/computers', 'all_set')->name('ra.admin.computers.set');
});
// Stop has its own allowance, so a busy page can never use it up.
Route::post('/pos/this-computer/{id}/stop', [C::class, 'stop'])->whereNumber('id')->middleware(['auth', 'throttle:120,1,ra-computer-stop'])->name('ra.computer.stop');
Route::get('/pos/this-computer/{id}/help', [C::class, 'helpState'])->whereNumber('id')->middleware(['auth', 'throttle:60,1,ra-computer-help'])->name('ra.computer.help.state');
Route::post('/pos/computer-help/eva', [H::class, 'eva'])->middleware(['auth', 'throttle:60,1,ra-computer-help-eva'])->name('ra.computer.help.eva');
// Repair Access's own page: named staff with two-step sign-in.
Route::middleware(['auth'])->controller(H::class)->prefix('admin/computer-help')->group(function () {
    Route::get('/', 'index')->middleware('throttle:60,1,ra-help')->name('ra.admin.computer_help');
    Route::post('/{uid}/offer', 'offer')->whereUuid('uid')->middleware('throttle:20,1,ra-help-offer')->name('ra.admin.computer_help.offer');
    Route::get('/{uid}', 'show')->whereUuid('uid')->middleware('throttle:60,1,ra-help')->name('ra.admin.computer_help.show');
    Route::get('/{uid}/picture', 'picture')->whereUuid('uid')->middleware('throttle:150,1,ra-help-picture')->name('ra.admin.computer_help.picture');
    Route::post('/{uid}/end', 'end')->whereUuid('uid')->middleware('throttle:60,1,ra-help-end')->name('ra.admin.computer_help.end');
});
