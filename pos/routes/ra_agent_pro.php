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

// Talk to Eva: a voice test for the shops named in RA_AGENT_PRO_VOICE_SHOPS. Everyone else gets "not found".
Route::middleware('auth')->controller(\App\Http\Controllers\RaEvaController::class)->prefix('pos/eva')->group(function () {
    Route::get('/', 'show')->middleware('throttle:60,1,ra-eva')->name('ra.eva');
    Route::post('/start', 'start')->middleware('throttle:6,1,ra-eva-start')->name('ra.eva.start');
    Route::post('/labels', 'labels')->middleware('throttle:240,1,ra-eva-labels')->name('ra.eva.labels');
    Route::post('/words', 'words')->middleware('throttle:120,1,ra-eva-words')->name('ra.eva.words');
    Route::post('/end', 'end')->middleware('throttle:30,1,ra-eva-end')->name('ra.eva.end');
});
// Reminders and alerts (RA_EVA_REMINDERS_SHOPS, off by default).
Route::middleware('auth')->controller(\App\Http\Controllers\RaEvaRemindersController::class)->prefix('pos/eva')->group(function () {
    Route::get('/alerts', 'index')->middleware('throttle:60,1,ra-eva-alerts')->name('ra.eva.alerts');
    Route::get('/alerts/new', 'fresh')->middleware('throttle:30,1,ra-eva-fresh')->name('ra.eva.alerts.fresh');
    Route::post('/alerts/marketplace', 'marketplace')->middleware('throttle:30,1,ra-eva-marketplace')->name('ra.eva.alerts.marketplace');
    Route::post('/alerts', 'choose')->middleware('throttle:60,1,ra-eva-choose')->name('ra.eva.alerts.choose');
    Route::post('/reminders', 'change')->middleware('throttle:60,1,ra-eva-reminders')->name('ra.eva.reminders');
});
// What Eva remembers about one shop (RA_EVA_SHOP_NOTES_SHOPS, off by default).
Route::middleware('auth')->controller(\App\Http\Controllers\RaEvaShopNotesController::class)->prefix('pos/eva')->group(function () {
    Route::get('/remembers', 'index')->middleware('throttle:60,1,ra-eva-notes')->name('ra.eva.notes');
    Route::post('/remembers', 'change')->middleware('throttle:60,1,ra-eva-notes-change')->name('ra.eva.notes.change');
});
// A person's own emails with Eva's help, made-up ones for now (RA_MY_EMAIL_SHOPS, off by default).
Route::middleware('auth')->controller(\App\Http\Controllers\RaMyEmailController::class)->prefix('pos/my-emails')->group(function () {
    Route::get('/', 'index')->middleware('throttle:120,1,ra-my-email')->name('ra.my_email');
    Route::post('/samples', 'samples')->middleware('throttle:20,1,ra-my-email-samples')->name('ra.my_email.samples');
    Route::post('/eva', 'eva')->middleware('throttle:60,1,ra-my-email-eva')->name('ra.my_email.eva');
    Route::get('/{id}', 'show')->whereNumber('id')->middleware('throttle:120,1,ra-my-email')->name('ra.my_email.show');
    Route::post('/{id}/draft', 'draft')->whereNumber('id')->middleware('throttle:60,1,ra-my-email-draft')->name('ra.my_email.draft');
    Route::post('/{id}/send', 'send')->whereNumber('id')->middleware('throttle:20,1,ra-my-email-send')->name('ra.my_email.send');
});

// The five set jobs (RA_SHOP_JOBS_SHOPS, off by default).
Route::middleware('auth')->controller(\App\Http\Controllers\RaShopJobsController::class)->group(function () {
    Route::get('/pos/shop-jobs', 'index')->name('ra.shop_jobs');
    Route::post('/pos/shop-jobs/words/{job}', 'words')->where('job', '[a-z]+')->middleware('throttle:20,1,ra-shop-job-words')->name('ra.shop_jobs.words');
    Route::get('/pos/shop-jobs/late', 'late')->name('ra.shop_jobs.late');
    Route::post('/pos/shop-jobs/late/{id}', 'answer')->whereNumber('id')->middleware('throttle:60,1,ra-shop-job-late')->name('ra.shop_jobs.answer');
    Route::get('/pos/shop-jobs/{id}', 'show')->whereNumber('id')->name('ra.shop_jobs.show');
    Route::post('/pos/shop-jobs/{job}', 'save')->where('job', '[a-z]+')->middleware('throttle:60,1,ra-shop-jobs')->name('ra.shop_jobs.save');
    Route::match(['get', 'post'], '/admin/shop-jobs', 'plans')->name('ra.admin.shop_jobs');
});

Route::middleware('auth')->controller(Admin::class)->prefix('admin/agent-pro')->group(function () {
    Route::get('/', 'index')->name('ra.admin.agent-pro');
    Route::post('/', 'save')->name('ra.admin.agent-pro.save');
    Route::post('/shops', 'shop')->name('ra.admin.agent-pro.shop');
    Route::post('/requests/{id}', 'lead')->whereNumber('id')->name('ra.admin.agent-pro.lead');
});
