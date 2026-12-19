<?php

use App\Http\Controllers\RaBusinessEmailController as E;
use Illuminate\Support\Facades\Route;

// Business Email inside POS. Every route 404s while RA_BUSINESS_EMAIL_ENABLED is off.
Route::middleware(['web', 'auth'])->prefix('pos/email')->name('ra.email.')->group(function () {
    Route::get('/', [E::class, 'index'])->name('index');
    Route::get('/settings', [E::class, 'manage'])->name('manage');
    Route::get('/connect', [E::class, 'connectForm'])->name('connect');
    Route::post('/connect', [E::class, 'connect'])->middleware('throttle:6,1')->name('connect.store');
    Route::get('/{mb}/settings', [E::class, 'settings'])->whereNumber('mb')->name('settings');
    Route::post('/{mb}/reconnect', [E::class, 'reconnect'])->whereNumber('mb')->middleware('throttle:6,1')->name('reconnect');
    Route::post('/{mb}/password', [E::class, 'password'])->whereNumber('mb')->middleware('throttle:6,1')->name('password');
    Route::post('/{mb}/disconnect', [E::class, 'disconnect'])->whereNumber('mb')->name('disconnect');
    Route::post('/{mb}/marketing', [E::class, 'marketing'])->whereNumber('mb')->name('marketing');
    Route::post('/{mb}/assign', [E::class, 'assign'])->whereNumber('mb')->name('assign');
    Route::post('/{mb}/unassign/{user}', [E::class, 'unassign'])->whereNumber('mb')->whereNumber('user')->name('unassign');
    Route::get('/{mb}/compose', [E::class, 'compose'])->whereNumber('mb')->name('compose');
    Route::post('/{mb}/send', [E::class, 'send'])->whereNumber('mb')->middleware('throttle:20,1')->name('send');
    Route::post('/{mb}/drafts/{draft}/delete', [E::class, 'deleteDraft'])->whereNumber('mb')->whereNumber('draft')->name('drafts.delete');
    Route::get('/{mb}/{folder}', [E::class, 'folder'])->whereNumber('mb')->whereIn('folder', ['inbox', 'sent'])->middleware('throttle:60,1')->name('folder');
    Route::get('/{mb}/{folder}/{uid}', [E::class, 'message'])->whereNumber('mb')->whereIn('folder', ['inbox', 'sent'])->whereNumber('uid')->middleware('throttle:60,1')->name('message');
    Route::get('/{mb}/{folder}/{uid}/attachments/{aid}', [E::class, 'attachment'])->whereNumber('mb')->whereIn('folder', ['inbox', 'sent'])->whereNumber('uid')
        ->where('aid', '[0-9]{1,3}')->middleware('throttle:30,1')->name('attachment');
});

// Super Admin > Mailbox settings (18 Dec 2026): price and free trial per mailbox; charging stays off.
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/admin/mailbox-settings', [\App\Http\Controllers\RaMailboxPricingController::class, 'show'])->name('ra.admin.mailbox-settings');
    Route::post('/admin/mailbox-settings', [\App\Http\Controllers\RaMailboxPricingController::class, 'save'])->name('ra.admin.mailbox-settings.save');
});
