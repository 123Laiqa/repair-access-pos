<?php

use App\Http\Controllers\RaPrivacyLockController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->controller(RaPrivacyLockController::class)->group(function () {
    Route::get('/pos/settings/privacy-lock', 'show')->name('ra.privacy_lock');
    Route::post('/pos/settings/privacy-lock', 'lock')->middleware('throttle:10,1,ra-privacy-lock')->name('ra.privacy_lock.lock');

    Route::get('/admin/privacy-locks', 'adminIndex')->name('ra.admin.privacy_locks');
    Route::get('/admin/privacy-locks/{id}', 'adminShow')->whereNumber('id')->name('ra.admin.privacy_locks.show');
    Route::post('/admin/privacy-locks/{id}/email-code', 'adminEmailCode')->whereNumber('id')->middleware('throttle:5,10,ra-privacy-lock-code')->name('ra.admin.privacy_locks.email_code');
    Route::post('/admin/privacy-locks/{id}/verify', 'adminVerify')->whereNumber('id')->middleware('throttle:10,1,ra-privacy-lock-verify')->name('ra.admin.privacy_locks.verify');
    Route::post('/admin/privacy-locks/{id}/restore', 'adminRestore')->whereNumber('id')->name('ra.admin.privacy_locks.restore');
});
