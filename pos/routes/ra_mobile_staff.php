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
    Route::get('/stock', [Api::class, 'stock'])->middleware('throttle:120,1')->name('stock');
    Route::post('/sessions/{id}/revoke', [Api::class, 'revoke'])->whereNumber('id')->middleware('throttle:30,1')->name('revoke');
});

// Trade buyer apps (17 Dec 2026): an invited shop's owner or manager orders from its suppliers. Also needs trade buying on.
Route::prefix('api/v1/staff/trade')->name('ra.staff-api.trade.')->controller(\App\Http\Controllers\RaMobileTradeApiController::class)->group(function () {
    Route::get('/suppliers', 'suppliers')->middleware('throttle:120,1')->name('suppliers');
    Route::get('/catalogue', 'catalogue')->middleware('throttle:120,1')->name('catalogue');
    Route::get('/orders', 'orders')->middleware('throttle:120,1')->name('orders');
    Route::post('/orders', 'place')->middleware('throttle:30,1')->name('place');
    Route::post('/orders/{id}/cancel', 'cancel')->whereNumber('id')->middleware('throttle:30,1')->name('cancel');
});

Route::middleware(['auth', 'throttle:60,1'])->group(function () {
    Route::get('/account/phones', [Web::class, 'index'])->name('ra.mobile_sessions.index');
    Route::post('/account/phones/{id}/sign-out', [Web::class, 'revoke'])->whereNumber('id')->name('ra.mobile_sessions.revoke');
});
