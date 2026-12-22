<?php

use App\Http\Controllers\AskAiController as A;
use Illuminate\Support\Facades\Route;

// Staff chat with the models on our own server. 404 until switched on at /admin/ask-ai.
Route::middleware('auth')->group(function () {
    Route::get('/ask-ai/{chat?}', [A::class, 'show'])->whereNumber('chat')->name('ask-ai');
    Route::post('/ask-ai', [A::class, 'ask'])->middleware('throttle:15,1')->name('ask-ai.ask');
    Route::get('/ask-ai/{chat}/messages', [A::class, 'messages'])->whereNumber('chat')->middleware('throttle:60,1')->name('ask-ai.messages');
    Route::post('/ask-ai/{chat}/delete', [A::class, 'delete'])->whereNumber('chat')->name('ask-ai.delete');
    Route::middleware('can.crm:admin.users')->group(function () {
        Route::get('/admin/ask-ai', [A::class, 'admin'])->name('admin.ask-ai');
        Route::post('/admin/ask-ai', [A::class, 'save'])->name('admin.ask-ai.save');
    });
});
