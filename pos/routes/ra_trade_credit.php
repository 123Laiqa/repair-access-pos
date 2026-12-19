<?php

use App\Http\Controllers\RaCreditAccountsController as C;
use Illuminate\Support\Facades\Route;

// Trade credit (sell on account). Gated by RA_TRADE_CREDIT and the shop's trade-credit switch (off by default).
Route::middleware(['auth', 'throttle:60,1'])->prefix('pos/credit-accounts')->name('ra.credit-accounts.')->group(function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::post('/', [C::class, 'store'])->name('store');
    Route::get('/reports/aged-debt', [C::class, 'agedDebt'])->name('aged');
    Route::get('/reports/ledger', [C::class, 'ledger'])->name('ledger');
    Route::get('/{customer}', [C::class, 'show'])->whereNumber('customer')->name('show');
    Route::post('/{customer}', [C::class, 'update'])->whereNumber('customer')->name('update');
    Route::post('/{customer}/payments', [C::class, 'receive'])->whereNumber('customer')->middleware('throttle:20,1')->name('payments');
    Route::get('/{customer}/statement', [C::class, 'statement'])->whereNumber('customer')->name('statement');
});
