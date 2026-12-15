<?php

use App\Http\Controllers\RaZapierApiController as Z;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// Batch 13: API for the Repair Access Zapier app. Bearer API key only (no session); off unless RA_ZAPIER is on.
Route::prefix('api/zapier/v1')->withoutMiddleware([ValidateCsrfToken::class])->group(function () {
    Route::get('/me', [Z::class, 'me'])->name('ra.zapier.me');
    Route::post('/hooks', [Z::class, 'subscribe'])->name('ra.zapier.subscribe');
    Route::delete('/hooks/{hook}', [Z::class, 'unsubscribe'])->whereNumber('hook')->name('ra.zapier.unsubscribe');
    Route::get('/samples/{event}', [Z::class, 'samples'])->where('event', '[a-z._]{3,40}')->name('ra.zapier.samples');
    Route::post('/customers', [Z::class, 'createCustomer'])->name('ra.zapier.customers');
    Route::get('/repairs', [Z::class, 'findRepair'])->name('ra.zapier.repairs');
});
