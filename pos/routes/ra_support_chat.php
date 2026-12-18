<?php

use App\Http\Controllers\RaSupportChatController as C;
use Illuminate\Support\Facades\Route;

// Repair Agent support chat (18 Dec 2026). Every route 404s while RA_SUPPORT_CHAT_ENABLED is off.
Route::middleware('auth')->group(function () {
    Route::get('/pos/support-chat', [C::class, 'state'])->middleware('throttle:90,1')->name('ra.support_chat.state');
    Route::post('/pos/support-chat', [C::class, 'send'])->middleware('throttle:30,1')->name('ra.support_chat.send');
    Route::get('/admin/support-chats', [C::class, 'index'])->name('ra.support_chat.index');
    Route::get('/admin/support-chats/{id}', [C::class, 'show'])->whereNumber('id')->name('ra.support_chat.show');
    Route::post('/admin/support-chats/{id}/reply', [C::class, 'reply'])->whereNumber('id')->middleware('throttle:60,1')->name('ra.support_chat.reply');
    Route::post('/admin/support-chats/{id}/close', [C::class, 'close'])->whereNumber('id')->name('ra.support_chat.close');
});
