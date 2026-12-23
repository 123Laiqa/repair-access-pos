<?php

use App\Http\Controllers\RaStaffHoursController as C;
use Illuminate\Support\Facades\Route;

// Staff hours and pay. Gated per shop by the staff-hours switch (off by default).
Route::middleware(['auth', 'throttle:90,1,ra-hours'])->prefix('pos/hours')->group(function () {
    Route::get('/', [C::class, 'mine'])->name('ra.hours');
    Route::post('/clock', [C::class, 'clock'])->name('ra.hours.clock');
    Route::post('/clock-pin', [C::class, 'clockPin'])->middleware('throttle:20,1,ra-hours-pin')->name('ra.hours.clock_pin');
    Route::post('/pin', [C::class, 'setPin'])->middleware('throttle:10,1,ra-till-pin')->name('ra.hours.pin');
    Route::get('/team', [C::class, 'team'])->name('ra.hours.team');
    Route::get('/team/download', [C::class, 'download'])->name('ra.hours.download');
    Route::get('/shift/new', [C::class, 'editShift'])->name('ra.hours.shift.new');
    Route::get('/shift/{shift}', [C::class, 'editShift'])->whereNumber('shift')->name('ra.hours.shift');
    Route::post('/shift/{shift?}', [C::class, 'saveShift'])->whereNumber('shift')->name('ra.hours.shift.save');
    Route::delete('/shift/{shift}', [C::class, 'removeShift'])->whereNumber('shift')->name('ra.hours.shift.remove');
    Route::get('/productivity', [C::class, 'productivity'])->name('ra.hours.productivity');
    Route::get('/activity', [C::class, 'activity'])->name('ra.hours.activity');
    Route::get('/pay', [C::class, 'pay'])->name('ra.hours.pay');
    Route::post('/pay/rates', [C::class, 'saveRate'])->name('ra.hours.rate');
    Route::post('/pay/runs', [C::class, 'createRun'])->name('ra.hours.run.create');
    Route::get('/pay/runs/{run}', [C::class, 'run'])->whereNumber('run')->name('ra.hours.run');
    Route::get('/pay/runs/{run}/download', [C::class, 'downloadRun'])->whereNumber('run')->name('ra.hours.run.download');
    Route::delete('/pay/runs/{run}', [C::class, 'cancelRun'])->whereNumber('run')->name('ra.hours.run.cancel');
    Route::post('/pay/runs/{run}/lines/{line}/{what}', [C::class, 'line'])->whereNumber(['run', 'line'])->whereIn('what', ['extra', 'paid', 'unpaid'])->name('ra.hours.line');
});
