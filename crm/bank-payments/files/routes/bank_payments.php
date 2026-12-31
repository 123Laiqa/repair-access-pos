<?php

use App\Http\Controllers\BankPaymentController as B;
use Illuminate\Support\Facades\Route;

// Shops' bank transfers to us, with the screenshots they sent Eva. Our team checks the bank and answers here.
Route::middleware(['auth', 'can.crm:finance.manage,finance.authorise'])->prefix('/bank-payments')->group(function () {
    Route::get('/', [B::class, 'index'])->middleware('throttle:60,1')->name('bank-payments');
    Route::get('/{payment}/picture/{picture}', [B::class, 'picture'])->whereNumber(['payment', 'picture'])->middleware('throttle:60,1')->name('bank-payments.picture');
    Route::post('/{payment}', [B::class, 'decide'])->whereNumber('payment')->middleware('throttle:30,1')->name('bank-payments.decide');
});
