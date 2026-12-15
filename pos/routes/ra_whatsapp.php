<?php

use App\Http\Controllers\RaWhatsAppWebhookController as C;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// Competitor gaps batch 11 (15 Dec 2026). Meta's webhook for WhatsApp delivery updates and STOP replies.
// Answers 404 unless RA_WHATSAPP=true and RA_WHATSAPP_PROVIDER=meta.
Route::get('/hooks/whatsapp', [C::class, 'verify'])->middleware('throttle:30,1')->name('ra.whatsapp.verify');
Route::post('/hooks/whatsapp', [C::class, 'receive'])->withoutMiddleware(ValidateCsrfToken::class)->middleware('throttle:600,1')->name('ra.whatsapp.receive');
