<?php

use App\Http\Controllers\RaLoyaltyController as C;
use Illuminate\Support\Facades\Route;

// Customer loyalty points. Gated per shop by the loyalty-points switch (off by default).
Route::middleware(['auth', 'throttle:60,1'])->prefix('pos/loyalty')->name('ra.loyalty.')->group(function () {
    Route::get('/settings', [C::class, 'settings'])->name('settings');
    Route::post('/settings', [C::class, 'saveSettings'])->name('settings.save');
    Route::get('/customers/{id}', [C::class, 'customer'])->whereNumber('id')->name('customer');
    Route::post('/customers/{id}/adjust', [C::class, 'adjust'])->whereNumber('id')->name('adjust');
});
