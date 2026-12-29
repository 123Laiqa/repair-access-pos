<?php

use App\Http\Controllers\RaLiveChatAiController as A;
use App\Http\Controllers\RaLiveChatStaffController as S;
use App\Http\Controllers\RaLiveChatVisitorController as V;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// Website live chat (17 Dec 2026). Every route 404s while RA_LIVE_CHAT_ENABLED is off, and the website routes
// also 404 until the shop switches chat on in Live Chat → Settings.

// Visitors, on the shop's own registered website domain (the shop and branch come from the domain).
Route::middleware([\App\Http\Middleware\ResolveLiveChatStorefront::class])->prefix('storefront/account/chat')->group(function () {
    Route::get('widget.js', [V::class, 'script'])->middleware('throttle:60,1,live-chat-script');
    Route::get('status', [V::class, 'status'])->middleware('throttle:60,1,live-chat-status');
    Route::get('quote', [V::class, 'quote'])->middleware('throttle:30,1,live-chat-quote');
    Route::post('threads', [V::class, 'start'])->middleware('throttle:5,10,live-chat-start');
    Route::get('threads/{id}', [V::class, 'show'])->where('id', '[a-z0-9]{32}')->middleware('throttle:90,1,live-chat-poll');
    Route::post('threads/{id}/messages', [V::class, 'post'])->where('id', '[a-z0-9]{32}')->middleware('throttle:30,1,live-chat-post');
    Route::post('threads/{id}/person', [V::class, 'person'])->where('id', '[a-z0-9]{32}')->middleware('throttle:10,1,live-chat-person');
});

// POS staff inbox and owner settings.
Route::middleware('auth')->prefix('pos/live-chat')->name('ra.live_chat.')->controller(S::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/counts', 'counts')->middleware('throttle:60,1')->name('counts');
    Route::get('/settings', 'settings')->name('settings');
    Route::post('/settings', 'saveSettings')->middleware('throttle:20,1')->name('settings.save');
    Route::post('/agent-request', 'agentRequest')->middleware('throttle:20,1')->name('agent_request');
    Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    Route::get('/{id}/poll', 'poll')->whereNumber('id')->middleware('throttle:120,1')->name('poll');
    Route::post('/{id}/reply', 'reply')->whereNumber('id')->middleware('throttle:60,1')->name('reply');
    Route::post('/{id}/eva', 'sendDraft')->whereNumber('id')->middleware('throttle:60,1')->name('eva');
    Route::post('/{id}/assign', 'assign')->whereNumber('id')->name('assign');
    Route::post('/{id}/status', 'status')->whereNumber('id')->name('status');
    Route::post('/{id}/take-over', 'takeOver')->whereNumber('id')->name('take_over');
    Route::post('/{id}/return-to-ai', 'returnToAi')->whereNumber('id')->name('return_to_ai');
});

// AI worker contract (server-to-server, Bearer token). 404 unless RA_LIVE_CHAT_AI_AVAILABLE and a token are set.
Route::prefix('api/live-chat/ai')->withoutMiddleware([ValidateCsrfToken::class])->middleware('throttle:120,1,live-chat-ai')->controller(A::class)->group(function () {
    Route::post('jobs/claim', 'claim');
    Route::post('jobs/{job}/reply', 'reply')->whereNumber('job');
    Route::post('jobs/{job}/handoff', 'handoff')->whereNumber('job');
    Route::get('jobs/{job}/quote', 'quote')->whereNumber('job');
});
