<?php

use App\Http\Controllers\RaComputersController as C;
use Illuminate\Support\Facades\Route;

// Eva and screen help on a shop's own computer. The shop pages answer 404 unless RA_COMPUTER_SHOPS names the shop.
Route::middleware(['auth', 'throttle:60,1,ra-computer'])->controller(C::class)->group(function () {
    Route::get('/pos/this-computer/{id}', 'show')->whereNumber('id')->name('ra.computer');
    Route::post('/pos/this-computer/{id}', 'save')->whereNumber('id')->name('ra.computer.save');
    Route::post('/pos/this-computer/{id}/sites', 'addSite')->whereNumber('id')->name('ra.computer.site');
    Route::delete('/pos/this-computer/{id}/sites', 'dropSite')->whereNumber('id')->name('ra.computer.site.drop');
    Route::get('/pos/this-computer/{id}/record', 'record')->whereNumber('id')->name('ra.computer.record');
    Route::get('/admin/computers', 'all')->name('ra.admin.computers');
    Route::post('/admin/computers', 'all_set')->name('ra.admin.computers.set');
});
// Stop has its own allowance, so a busy page can never use it up.
Route::post('/pos/this-computer/{id}/stop', [C::class, 'stop'])->whereNumber('id')->middleware(['auth', 'throttle:120,1,ra-computer-stop'])->name('ra.computer.stop');
