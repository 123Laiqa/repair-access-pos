<?php

use App\Http\Controllers\RaEmailDesignsController as C;
use Illuminate\Support\Facades\Route;

// Customer email designs. Every action refuses (404) while RA_EMAIL_DESIGNS is off.
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/pos/settings/customer-emails', [C::class, 'index'])->name('ra.email-designs.index');
    Route::post('/pos/settings/customer-emails/apply-all', [C::class, 'applyAll'])->name('ra.email-designs.apply-all');
    Route::post('/pos/settings/customer-emails/reset-all', [C::class, 'resetAll'])->name('ra.email-designs.reset-all');
    Route::get('/pos/settings/customer-emails/{key}', [C::class, 'edit'])->where('key', '[a-z_]{3,40}')->name('ra.email-designs.edit');
    Route::get('/pos/settings/customer-emails/{key}/preview', [C::class, 'preview'])->where('key', '[a-z_]{3,40}')->middleware('throttle:120,1')->name('ra.email-designs.preview');
    Route::post('/pos/settings/customer-emails/{key}', [C::class, 'save'])->where('key', '[a-z_]{3,40}')->name('ra.email-designs.save');
    Route::post('/pos/settings/customer-emails/{key}/reset', [C::class, 'reset'])->where('key', '[a-z_]{3,40}')->name('ra.email-designs.reset');
    Route::post('/pos/settings/customer-emails/{key}/test', [C::class, 'test'])->where('key', '[a-z_]{3,40}')->middleware('throttle:6,1')->name('ra.email-designs.test');
    Route::get('/admin/email-designs', [C::class, 'admin'])->name('ra.admin.email-designs');
    Route::post('/admin/email-designs', [C::class, 'adminBlock'])->name('ra.admin.email-designs.block');
});
