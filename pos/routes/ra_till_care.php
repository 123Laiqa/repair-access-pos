<?php

use App\Http\Controllers\RaTillCareController as C;
use Illuminate\Support\Facades\Route;

// Till care (till-care switch, off by default).
Route::middleware(['auth', 'throttle:180,1,ra-till-care'])->group(function () {
    Route::get('/pos/till-setup', [C::class, 'settings'])->name('ra.till-care');
    Route::post('/pos/till-setup', [C::class, 'save'])->name('ra.till-care.save');
    Route::post('/pos/till-setup/tills', [C::class, 'addTill'])->name('ra.till-care.tills');
    Route::delete('/pos/till-setup/tills/{till}', [C::class, 'removeTill'])->whereNumber('till')->name('ra.till-care.tills.remove');
    Route::post('/pos/till-setup/suggestions', [C::class, 'addRule'])->name('ra.till-care.rules');
    Route::delete('/pos/till-setup/suggestions/{rule}', [C::class, 'removeRule'])->whereNumber('rule')->name('ra.till-care.rules.remove');
    Route::get('/pos/checkout/suggest', [C::class, 'suggest'])->name('ra.till-care.suggest');
    Route::get('/pos/checkout/warranty', [C::class, 'warranty'])->name('ra.till-care.warranty');
    Route::post('/pos/returns/{return}/restocking-fee', [C::class, 'fee'])->whereNumber('return')->name('ra.till-care.fee');
    Route::get('/pos/my-pin', [C::class, 'pin'])->name('ra.till-care.pin');
    Route::post('/pos/my-pin', [C::class, 'savePin'])->middleware('throttle:10,1,ra-till-pin')->name('ra.till-care.pin.save');
    Route::get('/pos/locked', [C::class, 'locked'])->name('ra.lock');
    Route::post('/pos/lock', [C::class, 'lock'])->name('ra.lock.on');
    Route::post('/pos/unlock', [C::class, 'open'])->middleware('throttle:20,1,ra-unlock')->name('ra.lock.open');
    Route::post('/pos/change-person', [C::class, 'switch'])->middleware('throttle:20,1,ra-unlock')->name('ra.lock.switch');
});
