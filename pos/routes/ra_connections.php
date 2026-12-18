<?php

use App\Http\Controllers\RaConnectionsController as C;
use Illuminate\Support\Facades\Route;

// Competitor gaps batch 8 (15 Dec 2026). Switches in config/ra_connections.php, all off by default.
Route::middleware('auth')->group(function () {
    Route::get('/pos/device-checks', [C::class, 'checks'])->name('ra.device-checks');
    Route::post('/pos/device-checks', [C::class, 'runCheck'])->middleware('throttle:20,1')->name('ra.device-checks.run');
    Route::post('/pos/device-checks/format', [C::class, 'formatCheck'])->middleware('throttle:60,1')->name('ra.device-checks.format');
    Route::get('/pos/woocommerce', [C::class, 'woo'])->name('ra.woocommerce');
    Route::post('/pos/woocommerce', [C::class, 'saveWoo'])->middleware('throttle:10,1')->name('ra.woocommerce.save');
    Route::post('/pos/woocommerce/{action}', [C::class, 'wooAction'])->whereIn('action', ['test', 'start', 'pause', 'sync', 'disconnect'])
        ->middleware('throttle:10,1')->name('ra.woocommerce.action');
    Route::get('/pos/shipstation', [C::class, 'shipstation'])->name('ra.shipstation');
    Route::post('/pos/shipstation', [C::class, 'shipstationSave'])->middleware('throttle:10,1')->name('ra.shipstation.save');
    Route::post('/pos/shipstation/{action}', [C::class, 'shipstationAction'])->whereIn('action', ['start', 'pause', 'sync', 'disconnect'])->middleware('throttle:10,1')->name('ra.shipstation.action');
    Route::get('/pos/klaviyo', [C::class, 'klaviyo'])->name('ra.klaviyo');
    Route::post('/pos/klaviyo', [C::class, 'klaviyoSave'])->middleware('throttle:10,1')->name('ra.klaviyo.save');
    Route::post('/pos/klaviyo/{action}', [C::class, 'klaviyoAction'])->whereIn('action', ['start', 'pause', 'sync', 'disconnect'])->middleware('throttle:10,1')->name('ra.klaviyo.action');
    Route::get('/pos/aircall', [C::class, 'aircall'])->name('ra.aircall');
    Route::post('/pos/aircall', [C::class, 'aircallSave'])->middleware('throttle:10,1')->name('ra.aircall.save');
    Route::post('/pos/aircall/{action}', [C::class, 'aircallAction'])->whereIn('action', ['start', 'pause', 'disconnect'])->middleware('throttle:10,1')->name('ra.aircall.action');
    Route::get('/pos/parcel2go', [C::class, 'parcel2go'])->name('ra.parcel2go');
    Route::post('/pos/parcel2go/quote', [C::class, 'parcel2go'])->middleware('throttle:20,1')->name('ra.parcel2go.quote');
    Route::post('/pos/parcel2go', [C::class, 'parcel2goSave'])->middleware('throttle:10,1')->name('ra.parcel2go.save');
    Route::get('/pos/mailchimp', [C::class, 'mailchimp'])->name('ra.mailchimp');
    Route::post('/pos/mailchimp', [C::class, 'mailchimpSave'])->middleware('throttle:10,1')->name('ra.mailchimp.save');
    Route::post('/pos/mailchimp/{action}', [C::class, 'mailchimpAction'])->whereIn('action', ['start', 'pause', 'sync', 'disconnect'])->middleware('throttle:10,1')->name('ra.mailchimp.action');
    Route::get('/pos/settings/pay-later/{provider}', [C::class, 'payLater'])->whereIn('provider', ['klarna', 'clearpay'])->name('ra.pay-later');
    Route::post('/pos/settings/pay-later/{provider}', [C::class, 'payLaterSave'])->whereIn('provider', ['klarna', 'clearpay'])->middleware('throttle:10,1')->name('ra.pay-later.save');
    Route::get('/pos/settings/paypal', [C::class, 'paypal'])->name('ra.paypal');
    Route::post('/pos/settings/paypal', [C::class, 'paypalSave'])->middleware('throttle:10,1')->name('ra.paypal.save');
    Route::post('/pos/woocommerce/orders/{id}/{action}', [C::class, 'wooOrder'])->whereNumber('id')->whereIn('action', ['accept', 'complete', 'ignore'])
        ->middleware('throttle:30,1')->name('ra.woocommerce.order');
});

// Aircall posts call events here (RA_AIRCALL). The secret address identifies the shop; nothing is returned about customers.
Route::post('/api/v1/aircall/{token}', [C::class, 'aircallHook'])->where('token', '[A-Za-z0-9]{48}')
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])->middleware('throttle:120,1')->name('ra.aircall.hook');
