<?php

use App\Http\Controllers\RaWalletController as W;
use Illuminate\Support\Facades\Route;

// 18 Dec build list item 8. Each action checks RA_INVITE_BUTTONS / RA_WALLET_ENABLED itself (404 while off).
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/pos/invite', [W::class, 'invite'])->name('ra.invite');
    Route::get('/pos/wallet', [W::class, 'wallet'])->name('ra.wallet');
    Route::post('/pos/wallet/connect', [W::class, 'connect'])->middleware('throttle:10,1')->name('ra.wallet.connect');
    Route::get('/pos/wallet/connected', [W::class, 'connected'])->name('ra.wallet.connected');
    Route::post('/pos/wallet/subscriptions', [W::class, 'subscriptions'])->name('ra.wallet.subscriptions');
    Route::post('/pos/trade-buying/orders/{id}/pay', [W::class, 'payTrade'])->whereNumber('id')->middleware('throttle:10,1')->name('ra.wallet.trade-pay');
    Route::get('/pos/trade-buying/orders/{id}/paid', [W::class, 'tradePaid'])->whereNumber('id')->name('ra.wallet.trade-paid');
    Route::get('/admin/wallet', [W::class, 'admin'])->name('ra.admin.wallet');
    Route::post('/admin/wallet/credit', [W::class, 'adminCredit'])->name('ra.admin.wallet.credit');
});
