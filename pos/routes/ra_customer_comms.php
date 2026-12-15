<?php

use App\Http\Controllers\RaCustomerCommsController as C;
use App\Http\Controllers\RaPublicRepairLinksController as P;
use Illuminate\Support\Facades\Route;

// Competitor gaps batch 1 (15 Dec 2026). Every feature is behind an RA_* switch that is off by default.
Route::middleware('auth')->group(function () {
    Route::get('/pos/repairs/{id}/customer-links', [C::class, 'repair'])->whereNumber('id')->name('ra.comms.repair');
    Route::post('/pos/repairs/{id}/customer-links/quote', [C::class, 'quoteLink'])->whereNumber('id')->name('ra.comms.quote-link');
    Route::post('/pos/repairs/{id}/customer-links/track/renew', [C::class, 'revokeTrack'])->whereNumber('id')->name('ra.comms.track-renew');
    Route::post('/pos/repairs/{id}/sms', [C::class, 'smsConsent'])->whereNumber('id')->name('ra.comms.sms-consent');
    Route::post('/pos/repairs/{id}/pay-links', [C::class, 'payLink'])->whereNumber('id')->middleware('throttle:20,1')->name('ra.comms.pay-link');
    Route::post('/pos/repairs/{id}/pay-links/{link}/cancel', [C::class, 'payCancel'])->whereNumber(['id', 'link'])->name('ra.comms.pay-cancel');
    Route::post('/pos/repairs/{id}/pay-links/{link}/check', [C::class, 'payCheck'])->whereNumber(['id', 'link'])->middleware('throttle:20,1')->name('ra.comms.pay-check');
    Route::match(['get', 'post'], '/pos/sms', [C::class, 'smsSettings'])->name('ra.sms');
    Route::get('/pos/customers/{customer}/erase', [C::class, 'erasePreview'])->whereNumber('customer')->name('ra.customers.erase');
    Route::post('/pos/customers/{customer}/erase', [C::class, 'erase'])->whereNumber('customer')->middleware('throttle:10,1')->name('ra.customers.erase.do');
    Route::get('/admin/sms', [C::class, 'adminSms'])->name('ra.admin.sms');
    Route::post('/admin/sms/bundles', [C::class, 'adminBundle'])->name('ra.admin.sms.bundle');
    Route::post('/admin/sms/bundles/{bundle}/toggle', [C::class, 'adminBundleToggle'])->whereNumber('bundle')->name('ra.admin.sms.bundle-toggle');
    Route::post('/admin/sms/credits', [C::class, 'adminCredit'])->name('ra.admin.sms.credit');
});

// Customer pages. Paths sit under /pos so they open on the shop's POS address.
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/pos/c/track/{token}', [P::class, 'track'])->where('token', '[A-Za-z0-9]{43}')->name('ra.public.track');
    Route::get('/pos/c/quote/{token}', [P::class, 'quote'])->where('token', '[A-Za-z0-9]{43}')->name('ra.public.quote');
    Route::post('/pos/c/quote/{token}', [P::class, 'decide'])->where('token', '[A-Za-z0-9]{43}')->middleware('throttle:10,1')->name('ra.public.quote.decide');
    Route::get('/pos/c/pay/{token}', [P::class, 'pay'])->where('token', '[A-Za-z0-9]{43}')->name('ra.public.pay');
    Route::post('/pos/c/pay/{token}', [P::class, 'payStart'])->where('token', '[A-Za-z0-9]{43}')->middleware('throttle:10,1')->name('ra.public.pay.start');
    Route::get('/pos/c/pay/{token}/done', [P::class, 'payDone'])->where('token', '[A-Za-z0-9]{43}')->name('ra.public.pay.done');
});
