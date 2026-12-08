<?php

use App\Http\Controllers\RaDisplaySignaturesController as C;
use Illuminate\Support\Facades\Route;

// Customer display signatures. Gated per shop by the customer-display-signatures switch (off by default).
Route::middleware(['auth', 'throttle:60,1'])->prefix('pos/customer-displays')->name('ra.displays.')->group(function () {
    Route::get('/', [C::class, 'displays'])->name('index');
    Route::post('/pair', [C::class, 'pair'])->name('pair');
    Route::post('/{id}/revoke', [C::class, 'revoke'])->whereNumber('id')->name('revoke');
    Route::get('/signatures/send', [C::class, 'send'])->name('signatures.send');
    Route::post('/signatures', [C::class, 'request'])->name('signatures.request');
    Route::get('/signatures/{id}', [C::class, 'show'])->whereNumber('id')->name('signatures.show');
    Route::post('/signatures/{id}/cancel', [C::class, 'cancel'])->whereNumber('id')->name('signatures.cancel');
});

// The display device itself: no session, bearer device token. CSRF-exempt (stateless).
Route::prefix('api/v1/display')->name('ra.display-device.')->group(function () {
    Route::post('/pair', [C::class, 'devicePair'])->middleware('throttle:10,1')->name('pair');
    Route::get('/current', [C::class, 'deviceCurrent'])->middleware('throttle:120,1')->name('current');
    Route::post('/requests/{id}/sign', [C::class, 'deviceSign'])->whereNumber('id')->middleware('throttle:20,1')->name('sign');
});
