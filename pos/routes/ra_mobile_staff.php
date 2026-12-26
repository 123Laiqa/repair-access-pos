<?php

use App\Http\Controllers\RaMobileSessionsController as Web;
use App\Http\Controllers\RaMobileStaffApiController as Api;
use Illuminate\Support\Facades\Route;

// 0110 staff mobile apps. Everything answers 404 unless RA_MOBILE_STAFF_API_ENABLED is on.
Route::prefix('api/v1/staff')->name('ra.staff-api.')->group(function () {
    Route::post('/auth/login', [Api::class, 'login'])->middleware('throttle:10,1')->name('login');
    Route::post('/auth/mfa', [Api::class, 'mfa'])->middleware('throttle:20,1')->name('mfa');
    Route::post('/auth/logout', [Api::class, 'logout'])->middleware('throttle:60,1')->name('logout');
    Route::get('/context', [Api::class, 'context'])->middleware('throttle:120,1')->name('context');
    Route::post('/context/branch', [Api::class, 'switchBranch'])->middleware('throttle:60,1')->name('branch');
    Route::get('/sessions', [Api::class, 'sessions'])->middleware('throttle:60,1')->name('sessions');
    Route::get('/home', [Api::class, 'home'])->middleware('throttle:120,1')->name('home');
    Route::get('/repairs', [Api::class, 'repairs'])->middleware('throttle:120,1')->name('repairs');
    Route::get('/repairs/{id}', [Api::class, 'repair'])->whereNumber('id')->middleware('throttle:120,1')->name('repair');
    Route::post('/repairs/{id}/status', [Api::class, 'repairStatus'])->whereNumber('id')->middleware('throttle:30,1')->name('repair_status');
    Route::get('/credit-accounts', [Api::class, 'creditAccounts'])->middleware('throttle:60,1')->name('credit_accounts');
    Route::post('/push-token', [Api::class, 'pushToken'])->middleware('throttle:30,1')->name('push_token');
    Route::get('/alerts', [Api::class, 'alerts'])->middleware('throttle:120,1')->name('alerts');
    Route::post('/alerts', [Api::class, 'alertChoices'])->middleware('throttle:60,1')->name('alert_choices');
    Route::post('/reminders', [Api::class, 'reminders'])->middleware('throttle:60,1')->name('reminders');
    Route::post('/stock/{id}/photo', [Api::class, 'photo'])->whereNumber('id')->middleware('throttle:30,1')->name('photo');
    Route::post('/sales', [Api::class, 'offlineSale'])->middleware('throttle:60,1')->name('offline_sale');
    Route::get('/card/setup', [Api::class, 'cardSetup'])->middleware('throttle:60,1')->name('card_setup');
    Route::post('/card/token', [Api::class, 'cardToken'])->middleware('throttle:30,1')->name('card_token');
    Route::post('/card/payments', [Api::class, 'cardStart'])->middleware('throttle:30,1')->name('card_start');
    Route::get('/card/payments/{id}', [Api::class, 'cardStatus'])->whereNumber('id')->middleware('throttle:120,1')->name('card_status');
    Route::post('/card/payments/{id}/cancel', [Api::class, 'cardCancel'])->whereNumber('id')->middleware('throttle:30,1')->name('card_cancel');
    Route::post('/card/sales', [Api::class, 'cardSale'])->middleware('throttle:30,1')->name('card_sale');
    Route::get('/stock', [Api::class, 'stock'])->middleware('throttle:120,1')->name('stock');
    Route::get('/damaged-stock', [Api::class, 'damagedStock'])->middleware('throttle:120,1')->name('damaged_stock');
    Route::post('/damaged-stock', [Api::class, 'logDamagedStock'])->middleware('throttle:30,1')->name('damaged_stock_log');
    Route::get('/page-help', [Api::class, 'pageHelp'])->middleware('throttle:120,1')->name('page_help');
    Route::post('/page-help/always', [Api::class, 'pageHelpAlways'])->middleware('throttle:30,1')->name('page_help_always');
    Route::post('/page-help/{id}', [Api::class, 'pageHelpAnswer'])->whereNumber('id')->middleware('throttle:30,1')->name('page_help_answer');
    Route::post('/sessions/{id}/revoke', [Api::class, 'revoke'])->whereNumber('id')->middleware('throttle:30,1')->name('revoke');
});

Route::middleware(['auth', 'throttle:60,1'])->group(function () {
    Route::get('/account/phones', [Web::class, 'index'])->name('ra.mobile_sessions.index');
    Route::post('/account/phones/{id}/sign-out', [Web::class, 'revoke'])->whereNumber('id')->name('ra.mobile_sessions.revoke');
});
