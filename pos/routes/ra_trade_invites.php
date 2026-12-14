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

Route::middleware('guest')->controller(RaTradeInvitesController::class)->group(function () {
    Route::get('/trade-invite/{token}', 'show')->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:30,1')->name('ra.trade-invite.show');
    Route::post('/trade-invite/{token}', 'accept')->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:10,1')->name('ra.trade-invite.accept');
});
