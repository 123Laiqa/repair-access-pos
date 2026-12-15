<?php

use App\Http\Controllers\RaCardTerminalController as T;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/pos/settings/card-terminals', [T::class, 'index'])->name('ra.terminals');
    Route::post('/pos/settings/card-terminals', [T::class, 'store'])->name('ra.terminals.store');
    Route::post('/pos/settings/card-terminals/{id}', [T::class, 'update'])->whereNumber('id')->name('ra.terminals.update');
    Route::post('/pos/settings/card-terminals/{id}/readers', [T::class, 'readers'])->whereNumber('id')->middleware('throttle:12,1')->name('ra.terminals.readers');
    Route::post('/pos/settings/card-terminals/{id}/pair', [T::class, 'pair'])->whereNumber('id')->middleware('throttle:12,1')->name('ra.terminals.pair');
    Route::post('/pos/settings/card-terminals/{id}/worldpay-licence', [T::class, 'worldpayLicence'])->whereNumber('id')->name('ra.terminals.worldpay.licence');
    Route::post('/pos/terminal-payments', [T::class, 'start'])->middleware('throttle:30,1')->name('ra.terminals.start');
    Route::get('/pos/terminal-payments/{id}', [T::class, 'status'])->whereNumber('id')->name('ra.terminals.status');
    Route::post('/pos/terminal-payments/{id}/cancel', [T::class, 'cancel'])->whereNumber('id')->name('ra.terminals.cancel');
    Route::post('/pos/terminal-payments/{id}/signature', [T::class, 'dojoSignature'])->whereNumber('id')->middleware('throttle:30,1')->name('ra.terminals.dojo.signature');
    Route::post('/pos/terminal-payments/{id}/worldpay-result', [T::class, 'worldpayResult'])->whereNumber('id')->name('ra.terminals.worldpay.result');
});
// SumUp posts transaction results here; the controller re-checks every result with SumUp.
Route::post('/payments/terminals/sumup/{token}', [T::class, 'sumupWebhook'])->where('token', '[A-Za-z0-9]{48}')
    ->withoutMiddleware([ValidateCsrfToken::class])->middleware('throttle:120,1')->name('ra.terminals.sumup.webhook');
// Dojo posts payment intent updates here; the result is always re-checked with Dojo.
Route::post('/payments/terminals/dojo/{token}', [T::class, 'dojoWebhook'])->where('token', '[A-Za-z0-9]{48}')
    ->withoutMiddleware([ValidateCsrfToken::class])->middleware('throttle:120,1')->name('ra.terminals.dojo.webhook');
