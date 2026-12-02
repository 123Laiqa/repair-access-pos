<?php

use App\Http\Controllers\RaRetailPaymentAccountController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/pos/payment-accounts/{sale}', [RaRetailPaymentAccountController::class, 'show'])
        ->whereNumber('sale')->name('ra.payment-accounts.show');
    Route::post('/pos/payment-accounts/{sale}/payments', [RaRetailPaymentAccountController::class, 'storePayment'])
        ->whereNumber('sale')->name('ra.payment-accounts.payments.store');
    Route::get('/pos/payment-events/{event}', [RaRetailPaymentAccountController::class, 'event'])
        ->whereNumber('event')->name('ra.payment-events.show');
    Route::get('/pos/account-credits/{credit}', [RaRetailPaymentAccountController::class, 'credit'])
        ->whereNumber('credit')->name('ra.account-credits.show');
});
