<?php

use App\Http\Controllers\RaWhatsAppPromosController as C;
use Illuminate\Support\Facades\Route;

// WhatsApp offers sent only after the owner approves each one (RA_WHATSAPP_PROMOS, off by default).
Route::middleware(['auth', 'throttle:60,1'])->prefix('pos/whatsapp-offers')->controller(C::class)->name('ra.whatsapp.promos')->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'store')->name('.store');
    Route::get('/{promo}', 'show')->whereNumber('promo')->name('.show');
    Route::post('/{promo}', 'update')->whereNumber('promo')->name('.update');
    Route::post('/{promo}/approve', 'approve')->whereNumber('promo')->middleware('throttle:10,1')->name('.approve');
    Route::post('/{promo}/cancel', 'cancel')->whereNumber('promo')->name('.cancel');
});

// The stop link in every marketing message. Works without signing in; changes only marketing choices.
Route::match(['get', 'post'], '/marketing/stop/{customer}/{channel}/{sig}', [C::class, 'stop'])
    ->whereNumber('customer')->where('channel', 'whatsapp|sms|email')->where('sig', '[a-f0-9]{32}')
    ->middleware('throttle:30,1')->name('ra.marketing.stop');
