<?php

use App\Http\Controllers\RaShutdownController;
use Illuminate\Support\Facades\Route;

// POS Shutdown (RA_SHUTDOWN_SHOPS, off by default).
Route::controller(RaShutdownController::class)->group(function () {
    Route::get('/close-or-reopen', 'choose')->name('ra.close_or_reopen');
    Route::get('/reopen', 'reopenForm')->name('ra.reopen');
    Route::post('/reopen', 'reopen')->middleware('throttle:20,1,ra-reopen')->name('ra.reopen.submit');
    Route::middleware('auth')->group(function () {
        Route::get('/pos/shutdown', 'show')->name('ra.shutdown');
        Route::post('/pos/shutdown', 'shut')->middleware('throttle:10,1,ra-shutdown')->name('ra.shutdown.shut');
        Route::post('/pos/shutdown/preferences', 'settings')->middleware('throttle:20,1,ra-shutdown-pref')->name('ra.shutdown.settings');
        Route::post('/pos/shutdown/passcode', 'passcode')->middleware('throttle:10,1,ra-shutdown-code')->name('ra.shutdown.passcode');
        Route::post('/admin/privacy-locks/passcode', 'support')->middleware('throttle:20,1,ra-reopen-support')->name('ra.admin.privacy_locks.passcode');
    });
});
