<?php

use App\Http\Controllers\RaCustomerAppController as App;
use App\Http\Controllers\RaCustomerMarketApiController as Api;
use App\Http\Controllers\StorefrontAccountController as Account;
use App\Http\Middleware\ResolveMarketSeller;
use Illuminate\Support\Facades\Route;

// 0125 shared customer marketplace app. Everything here is behind RA_CUSTOMER_MARKET_ENABLED (off by default).
Route::prefix('api/v1/market')->middleware([ResolveMarketSeller::class, 'throttle:90,1,customer-market'])->group(function () {
    Route::get('sellers', [Api::class, 'sellers']);
    Route::get('search', [Api::class, 'search'])->middleware('throttle:30,1,customer-market-search');
    // Q-CAP-3: one customer sign-in across shops. Each shop still sees only its own customers and orders.
    Route::get('account/session', [\App\Http\Controllers\RaMarketAccountController::class, 'sessionState']);
    Route::post('account/code', [\App\Http\Controllers\RaMarketAccountController::class, 'start'])->middleware('throttle:6,15,customer-market-send');
    Route::post('account/verify', [\App\Http\Controllers\RaMarketAccountController::class, 'verify'])->middleware('throttle:20,10,customer-market-verify');
    Route::post('account/logout', [\App\Http\Controllers\RaMarketAccountController::class, 'logout']);
    Route::get('account/orders', [\App\Http\Controllers\RaMarketAccountController::class, 'orders']);
    Route::prefix('sellers/{slug}')->where(['slug' => '[a-z0-9-]{3,60}'])->group(function () {
        Route::get('/', [Api::class, 'seller']);
        Route::get('catalogue', [Api::class, 'catalogue']);
        Route::post('requests', [Api::class, 'submit'])->middleware('throttle:20,1,customer-market-create');
        Route::get('requests/{reference}', [Account::class, 'status'])->where('reference', '(ORD|TRD|REP)-[A-Fa-f0-9]{12}');
        // Per-seller sign-in still works; a marketplace sign-in is matched to the seller's account by verified email.
        Route::get('account/session', [Account::class, 'sessionState']);
        Route::post('account/code', [Account::class, 'start'])->middleware('throttle:6,15,customer-market-send');
        Route::post('account/verify', [Account::class, 'verify'])->middleware('throttle:20,10,customer-market-verify');
        Route::get('account/history', [Account::class, 'history']);
        Route::post('account/logout', [Account::class, 'logout']);
    });
});

// Shop QR codes and links open this page; the app (once installed) handles the same path.
Route::get('/s/{slug}', [App::class, 'link'])->where('slug', '[a-z0-9-]{3,60}')->middleware('throttle:60,1')->name('ra.customer_app.link');

Route::middleware('auth')->group(function () {
    Route::get('/pos/customer-app', [App::class, 'index'])->name('ra.customer_app.index');
    Route::post('/pos/customer-app', [App::class, 'save'])->middleware('throttle:20,1')->name('ra.customer_app.save');
    Route::post('/pos/customer-app/items', [App::class, 'items'])->middleware('throttle:20,1')->name('ra.customer_app.items');
    Route::post('/pos/customer-app/submit', [App::class, 'submit'])->middleware('throttle:10,1')->name('ra.customer_app.submit');
    Route::get('/admin/customer-app', [App::class, 'admin'])->name('ra.admin.customer_app');
    Route::post('/admin/customer-app/{id}', [App::class, 'review'])->whereNumber('id')->middleware('throttle:30,1')->name('ra.admin.customer_app.review');
});
