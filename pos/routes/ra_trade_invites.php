<?php

use App\Http\Controllers\RaTradeInvitesController;
use Illuminate\Support\Facades\Route;

// Trade POS invited shops (14 Dec 2026, staging). Off unless RA_TRADE_INVITES_ENABLED is set.
Route::middleware('auth')->controller(RaTradeInvitesController::class)->group(function () {
    Route::get('/pos/invited-shops', 'index')->name('ra.trade-invites.index');
    Route::post('/pos/invited-shops', 'store')->middleware('throttle:20,1')->name('ra.trade-invites.store');
    Route::post('/pos/invited-shops/invites/{id}/resend', 'resend')->whereNumber('id')->middleware('throttle:20,1')->name('ra.trade-invites.resend');
    Route::post('/pos/invited-shops/invites/{id}/cancel', 'cancel')->whereNumber('id')->name('ra.trade-invites.cancel');
    Route::post('/pos/invited-shops/{shopId}/pos', 'pos')->whereNumber('shopId')->name('ra.trade-invites.pos');
});

// Batch 2: trade buying from the inviting trader. Off unless RA_TRADE_BUYING_ENABLED is set as well.
Route::middleware('auth')->controller(\App\Http\Controllers\RaTradeBuyingController::class)->group(function () {
    Route::get('/pos/trade-buying', 'index')->name('ra.trade-buying.index');
    Route::get('/pos/trade-buying/orders', 'sent')->name('ra.trade-buying.sent');
    Route::get('/pos/invited-shops/orders', 'received')->name('ra.trade-buying.received');
    Route::post('/pos/trade-buying/orders', 'store')->middleware('throttle:30,1')->name('ra.trade-buying.store');
    Route::post('/pos/trade-buying/orders/{id}/cancel', 'cancel')->whereNumber('id')->name('ra.trade-buying.cancel');
    Route::post('/pos/invited-shops/{shopId}/offer', 'offer')->whereNumber('shopId')->name('ra.trade-buying.offer');
    Route::post('/pos/invited-shops/orders/{id}/decision', 'decide')->whereNumber('id')->name('ra.trade-buying.decide');
});

// Existing shops: accept a supplier invite while signed in, see the supplier, switch back to direct management.
Route::middleware('auth')->controller(\App\Http\Controllers\RaTradeSupplierController::class)->group(function () {
    Route::get('/pos/supplier-invite/{token}', 'invite')->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:30,1')->name('ra.trade-supplier.invite');
    Route::post('/pos/supplier-invite/{token}', 'accept')->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:10,1')->name('ra.trade-supplier.accept');
    Route::get('/pos/trade-supplier', 'show')->name('ra.trade-supplier.show');
    Route::post('/pos/trade-supplier/direct', 'direct')->name('ra.trade-supplier.direct');
});

// Trader product/price alerts to linked shops, and the alerts a retail user received.
Route::middleware('auth')->controller(\App\Http\Controllers\RaTradeNotifyController::class)->group(function () {
    Route::get('/pos/invited-shops/alerts', 'index')->name('ra.trade-notify.index');
    Route::post('/pos/invited-shops/alerts', 'save')->name('ra.trade-notify.save');
    Route::post('/pos/invited-shops/alerts/send', 'send')->middleware('throttle:10,1')->name('ra.trade-notify.send');
    Route::post('/pos/invited-shops/{shopId}/tier', 'tier')->whereNumber('shopId')->name('ra.trade-notify.tier');
    Route::get('/pos/supplier-alerts', 'inbox')->name('ra.trade-notify.inbox');
});

// Super Admin pricing for invited shops (staging addendum 14 Dec).
Route::middleware('auth')->controller(\App\Http\Controllers\RaTradeInviteTermsController::class)->group(function () {
    Route::get('/admin/invited-shop-pricing', 'index')->name('ra.trade-invite-terms.index');
    Route::post('/admin/invited-shop-pricing/traders/{shopId}', 'trader')->whereNumber('shopId')->name('ra.trade-invite-terms.trader');
    Route::post('/admin/invited-shop-pricing/invites/{id}', 'invite')->whereNumber('id')->name('ra.trade-invite-terms.invite');
    Route::post('/admin/invited-shop-pricing/links/{id}/exclusive', 'exclusive')->whereNumber('id')->name('ra.trade-invite-terms.exclusive');
});

Route::middleware('guest')->controller(RaTradeInvitesController::class)->group(function () {
    Route::get('/trade-invite/{token}', 'show')->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:30,1')->name('ra.trade-invite.show');
    Route::post('/trade-invite/{token}', 'accept')->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:10,1')->name('ra.trade-invite.accept');
});
