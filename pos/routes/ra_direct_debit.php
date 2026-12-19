<?php

use App\Http\Controllers\RaDirectDebitController as C;
use Illuminate\Support\Facades\Route;

// Direct Debit (RA_DIRECT_DEBIT): the shop's "How you pay" page and Super Admin's overview. Collections need RA_DD_COLLECTIONS.
Route::middleware(['auth', 'throttle:60,1'])->controller(C::class)->group(function () {
    Route::get('/pos/billing/how-you-pay', 'show')->name('ra.direct-debit');
    Route::post('/pos/billing/direct-debit', 'start')->middleware('throttle:10,1')->name('ra.direct-debit.start');
    Route::post('/pos/billing/how-you-pay', 'method')->name('ra.direct-debit.method');
    Route::get('/admin/direct-debit', 'admin')->name('ra.admin.direct-debit');
});
