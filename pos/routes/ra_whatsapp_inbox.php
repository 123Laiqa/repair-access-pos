<?php

use App\Http\Controllers\RaWhatsAppInboxController as C;
use Illuminate\Support\Facades\Route;

// The shop's own WhatsApp number and inbox (RA_WHATSAPP_SHOP_NUMBERS, off by default).
Route::middleware(['auth', 'throttle:60,1'])->prefix('pos/whatsapp')->controller(C::class)->name('ra.whatsapp')->group(function () {
    Route::get('/', 'index');
    Route::post('/connect', 'connect')->middleware('throttle:10,1')->name('.connect');
    Route::post('/disconnect', 'disconnect')->name('.disconnect');
    Route::get('/{phone}', 'thread')->where('phone', '\+[0-9]{8,15}')->name('.thread');
    Route::post('/{phone}', 'reply')->where('phone', '\+[0-9]{8,15}')->middleware('throttle:30,1')->name('.reply');
});
