<?php

use App\Http\Controllers\RaManageFeaturesController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->controller(RaManageFeaturesController::class)->group(function () {
    Route::get('/pos/manage-features', 'index')->name('ra.features.shop');
    Route::post('/pos/manage-features/trade-preset', 'tradePreset')->middleware('throttle:20,1')->name('ra.features.trade_preset');
    Route::post('/pos/manage-features/{feature}', 'preference')->name('ra.features.preference');
    Route::get('/admin/manage-features', 'admin')->name('ra.features.admin');
    Route::post('/admin/manage-features/plans/{plan?}', 'plan')->whereNumber('plan')->name('ra.features.plan');
    Route::post('/admin/manage-features/shops/{shop}', 'assign')->whereNumber('shop')->name('ra.features.assign');
});

Route::middleware(['auth', 'throttle:40,1'])->prefix('pos/plugins')->name('ra.plugins.')->controller(\App\Http\Controllers\RaPluginCardsController::class)->group(function () {
    Route::post('/get', 'get')->name('get');
    Route::post('/ask', 'ask')->name('ask');
    Route::post('/requests/{id}', 'answer')->whereNumber('id')->name('answer');
    Route::post('/managers', 'managers')->name('managers');
});

Route::middleware('auth')->prefix('pos/ai-feature-chat')->name('ra.ai-feature-chat.')
    ->controller(\App\Http\Controllers\RaAiFeatureChatController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'submit')->middleware('throttle:12,1')->name('submit');
        Route::get('/{job}', 'status')->whereUuid('job')->middleware('throttle:90,1')->name('status');
        Route::post('/{job}/apply', 'apply')->whereUuid('job')->middleware('throttle:12,1')->name('apply');
    });

Route::prefix('api/v1/ai-feature-chat')
    ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
    ->middleware('throttle:30,1')
    ->controller(\App\Http\Controllers\RaAiFeatureChatController::class)->group(function () {
        Route::post('/claim', 'claim');
        Route::post('/{job}/finish', 'finish')->whereUuid('job');
    });

Route::middleware(['auth', 'throttle:12,1,eva-service'])->prefix('pos/ai-feature-chat/service')
    ->name('ra.ai-feature-chat.service.')->controller(\App\Http\Controllers\EvaServiceRequestController::class)->group(function () {
        Route::post('/preview', 'preview')->name('preview');
        Route::get('/queue', 'queue')->name('queue');
        Route::post('/{id}/confirm', 'confirm')->whereUuid('id')->name('confirm');
        Route::post('/{id}/review', 'review')->whereUuid('id')->name('review');
        Route::get('/{id}', 'status')->whereUuid('id')->name('status');
    });
