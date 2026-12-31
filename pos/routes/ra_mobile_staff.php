<?php

use App\Http\Controllers\RaMobileSessionsController as Web;
use App\Http\Controllers\RaMobileStaffApiController as Api;
use App\Http\Controllers\RaMobileDeskController as Desk;
use Illuminate\Support\Facades\Route;

// 0110 staff mobile apps. Everything answers 404 unless RA_MOBILE_STAFF_API_ENABLED is on.
Route::prefix('api/v1/staff')->name('ra.staff-api.')->group(function () {
    Route::post('/auth/login', [Api::class, 'login'])->middleware('throttle:10,1,staff-login')->name('login');
    Route::post('/auth/mfa', [Api::class, 'mfa'])->middleware('throttle:20,1,staff-mfa')->name('mfa');
    Route::post('/auth/skip', [Api::class, 'skip'])->middleware('throttle:20,1,staff-mfa')->name('skip');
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
    Route::get('/connector', [Api::class, 'connectorCards'])->middleware('throttle:120,1')->name('connector');
    Route::post('/connector/{ref}', [Api::class, 'connectorAnswer'])->middleware('throttle:30,1')->name('connector_answer');
    Route::get('/page-help', [Api::class, 'pageHelp'])->middleware('throttle:120,1')->name('page_help');
    Route::post('/page-help/always', [Api::class, 'pageHelpAlways'])->middleware('throttle:30,1')->name('page_help_always');
    Route::post('/page-help/{id}', [Api::class, 'pageHelpAnswer'])->whereNumber('id')->middleware('throttle:30,1')->name('page_help_answer');
    Route::post('/sessions/{id}/revoke', [Api::class, 'revoke'])->whereNumber('id')->middleware('throttle:30,1')->name('revoke');
    // The full app (RA_MOBILE_FULL_APP): what this shop's app looks like, and its Old dashboard on the phone.
    Route::get('/setup', [Desk::class, 'setup'])->middleware('throttle:240,1,staff-desk')->name('setup');
    // The POS's own pages and Eva inside the app (RA_MOBILE_APP_PAGES_SHOPS).
    Route::get('/pages', [\App\Http\Controllers\RaAppWebController::class, 'pages'])->middleware('throttle:60,1,staff-pages')->name('pages');
    Route::post('/web-pass', [\App\Http\Controllers\RaAppWebController::class, 'pass'])->middleware('throttle:120,1,staff-web-pass')->name('web_pass');
    Route::get('/desk', [Desk::class, 'desk'])->middleware('throttle:240,1,staff-desk')->name('desk');
    // The phone trader's view (RA_MOBILE_TRADE_SHOPS). One job is one page or button of the shop's phone pages; see App\Services\Phones\TradeApp.
    Route::get('/trade/{job}/{id?}', [\App\Http\Controllers\RaMobileTradeController::class, 'run'])->where(['job' => '[a-z-]+', 'id' => '[a-z0-9]+'])->middleware('throttle:300,1,staff-trade')->name('trade');
    Route::post('/trade/{job}/{id?}', [\App\Http\Controllers\RaMobileTradeController::class, 'run'])->where(['job' => '[a-z-]+', 'id' => '[a-z0-9]+'])->middleware('throttle:300,1,staff-trade-do')->name('trade.do');
    Route::get('/desk/people', [Desk::class, 'people'])->middleware('throttle:240,1,staff-desk')->name('desk.people');
    Route::get('/desk/prices', [Desk::class, 'prices'])->middleware('throttle:240,1,staff-desk')->name('desk.prices');
    Route::get('/desk/tickets/{id}', [Desk::class, 'ticket'])->where('id', '[a-f0-9]{24}')->middleware('throttle:240,1,staff-desk')->name('desk.ticket');
    Route::get('/desk/list/{page}', [Desk::class, 'list'])->where('page', '[a-z-]+')->middleware('throttle:240,1,staff-desk')->name('desk.list');
    Route::post('/desk/do/{action}/{id?}', [Desk::class, 'change'])->where(['action' => '[a-z-]+', 'id' => '[a-f0-9]{24}'])->middleware('throttle:60,1,staff-desk-do')->name('desk.do');
});

Route::get('/pos/app-open', [\App\Http\Controllers\RaAppWebController::class, 'open'])->middleware('throttle:120,1,app-open')->name('ra.app.open');

Route::middleware(['auth', 'throttle:60,1'])->group(function () {
    Route::get('/account/phones', [Web::class, 'index'])->name('ra.mobile_sessions.index');
    Route::post('/account/phones/{id}/sign-out', [Web::class, 'revoke'])->whereNumber('id')->name('ra.mobile_sessions.revoke');
});
