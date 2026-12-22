<?php

use Illuminate\Support\Facades\Route;

// CRM staff app pilot (Android/iOS). Off unless CRM_MOBILE_API_ENABLED is on (config/crm_mobile.php). No finance, payroll, HR or admin endpoints.
Route::prefix('v1/staff')->middleware(\App\Http\Middleware\MobileStaffEnabled::class)->group(function () {
    Route::post('auth/login', [\App\Http\Controllers\Api\MobileStaffController::class, 'login'])->middleware('throttle:10,1,crm-mobile-login');
    Route::post('auth/mfa', [\App\Http\Controllers\Api\MobileStaffController::class, 'mfa'])->middleware('throttle:20,1,crm-mobile-mfa');
    Route::middleware([\App\Http\Middleware\AuthenticateMobileStaff::class, 'throttle:120,1,crm-mobile'])->group(function () {
        Route::post('auth/logout', [\App\Http\Controllers\Api\MobileStaffController::class, 'logout']);
        Route::get('home', [\App\Http\Controllers\Api\MobileStaffController::class, 'home']);
        Route::get('tasks', [\App\Http\Controllers\Api\MobileStaffController::class, 'tasks']);
        Route::get('tasks/{id}', [\App\Http\Controllers\Api\MobileStaffController::class, 'task'])->whereNumber('id');
        Route::post('tasks/{id}/action', [\App\Http\Controllers\Api\MobileStaffController::class, 'taskAction'])->whereNumber('id')->middleware('throttle:30,1,crm-mobile-write');
        Route::get('follow-ups', [\App\Http\Controllers\Api\MobileStaffController::class, 'followUps']);
        Route::get('tickets', [\App\Http\Controllers\Api\MobileStaffController::class, 'tickets']);
        Route::get('tickets/{id}', [\App\Http\Controllers\Api\MobileStaffController::class, 'ticket'])->whereNumber('id');
        Route::post('tickets/{id}/status', [\App\Http\Controllers\Api\MobileStaffController::class, 'ticketStatus'])->whereNumber('id')->middleware('throttle:30,1,crm-mobile-write');
        Route::post('tickets/{id}/messages', [\App\Http\Controllers\Api\MobileStaffController::class, 'ticketMessage'])->whereNumber('id')->middleware('throttle:30,1,crm-mobile-write');
        // Batch 2 (Dec 22): clients, new tickets, ticket assignment, My day. Same services and access checks as the web pages.
        Route::get('clients', [\App\Http\Controllers\Api\MobileStaffMoreController::class, 'clients']);
        Route::get('clients/{id}', [\App\Http\Controllers\Api\MobileStaffMoreController::class, 'client'])->whereNumber('id');
        Route::post('clients/{id}/notes', [\App\Http\Controllers\Api\MobileStaffMoreController::class, 'clientNote'])->whereNumber('id')->middleware('throttle:30,1,crm-mobile-write');
        Route::get('ticket-options', [\App\Http\Controllers\Api\MobileStaffMoreController::class, 'ticketOptions']);
        Route::post('tickets', [\App\Http\Controllers\Api\MobileStaffMoreController::class, 'createTicket'])->middleware('throttle:30,1,crm-mobile-write');
        Route::post('tickets/{id}/assign', [\App\Http\Controllers\Api\MobileStaffMoreController::class, 'assignTicket'])->whereNumber('id')->middleware('throttle:30,1,crm-mobile-write');
        Route::get('my-day', [\App\Http\Controllers\Api\MobileStaffMoreController::class, 'myDay']);
        Route::post('my-day/blocks/{block}/check-in', [\App\Http\Controllers\Api\MobileStaffMoreController::class, 'checkIn'])->whereNumber('block')->middleware('throttle:30,1,crm-mobile-write');
        // Batch 3 (Dec 22): leads and renewals (read), Ask AI chat, phone alerts.
        Route::get('leads', [\App\Http\Controllers\Api\MobileStaffExtraController::class, 'leads']);
        Route::get('leads/{id}', [\App\Http\Controllers\Api\MobileStaffExtraController::class, 'lead'])->whereNumber('id');
        Route::get('renewals', [\App\Http\Controllers\Api\MobileStaffExtraController::class, 'renewals']);
        Route::get('ai/chats', [\App\Http\Controllers\Api\MobileStaffExtraController::class, 'aiChats']);
        Route::get('ai/chats/{chat}', [\App\Http\Controllers\Api\MobileStaffExtraController::class, 'aiChat'])->whereNumber('chat');
        Route::post('ai/ask', [\App\Http\Controllers\Api\MobileStaffExtraController::class, 'aiAsk'])->middleware('throttle:15,1,crm-mobile-ai');
        Route::get('alerts', [\App\Http\Controllers\Api\MobileStaffExtraController::class, 'alerts'])->middleware('throttle:30,1,crm-mobile-alerts');
        Route::get('alert-settings', [\App\Http\Controllers\Api\MobileStaffExtraController::class, 'alertSettings']);
        Route::post('alert-settings', [\App\Http\Controllers\Api\MobileStaffExtraController::class, 'saveAlertSettings'])->middleware('throttle:30,1,crm-mobile-write');
    });
});
