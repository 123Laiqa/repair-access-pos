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
    });
});
