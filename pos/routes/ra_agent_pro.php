<?php

use App\Http\Controllers\RaAgentProAdminController as Admin;
use App\Http\Controllers\RaAgentProApiController as Api;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// Repair Agent Pro, the owner's assistant app. Every address answers 404 while RA_AGENT_PRO is off.
Route::prefix('api/v1/agent-pro')->withoutMiddleware([ValidateCsrfToken::class])->controller(Api::class)->group(function () {
    Route::post('auth/login', 'login')->middleware('throttle:10,1,ra-agent-pro-login');
    Route::post('auth/mfa', 'mfa')->middleware('throttle:20,1,ra-agent-pro-mfa');
    Route::middleware('throttle:120,1,ra-agent-pro')->group(function () {
        Route::post('auth/logout', 'logout');
        Route::get('me', 'me');
        Route::get('chats', 'chats');
        Route::get('chats/{id}', 'chat')->whereNumber('id');
        Route::delete('chats/{id}', 'forget')->whereNumber('id');
        Route::delete('chats', 'forgetAll');
        Route::delete('notes/{id}', 'forgetNote')->whereNumber('id');
        Route::post('cards/{id}', 'decide')->whereNumber('id');
    });
    Route::post('messages', 'send')->middleware('throttle:30,1,ra-agent-pro-send');
});

Route::middleware('auth')->controller(Admin::class)->prefix('admin/agent-pro')->group(function () {
    Route::get('/', 'index')->name('ra.admin.agent-pro');
    Route::post('/', 'save')->name('ra.admin.agent-pro.save');
    Route::post('/shops', 'shop')->name('ra.admin.agent-pro.shop');
    Route::post('/requests/{id}', 'lead')->whereNumber('id')->name('ra.admin.agent-pro.lead');
});
