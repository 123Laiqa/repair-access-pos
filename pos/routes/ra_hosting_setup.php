<?php

use App\Http\Controllers\RaHostingSetupController as H;
use Illuminate\Support\Facades\Route;

// Super admin: signup auto-setup (controller rechecks the role).
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/admin/hosting-setup', [H::class, 'index'])->name('ra.admin.hosting');
    Route::post('/admin/hosting-setup/domains', [H::class, 'addDomain'])->middleware('throttle:30,1')->name('ra.admin.hosting.domain');
    Route::post('/admin/hosting-setup/domains/{id}/remove', [H::class, 'removeDomain'])->whereNumber('id')->middleware('throttle:30,1')->name('ra.admin.hosting.domain.remove');
    Route::post('/admin/hosting-setup/sync', [H::class, 'sync'])->middleware('throttle:6,1')->name('ra.admin.hosting.sync');
    Route::post('/admin/hosting-setup/{id}', [H::class, 'update'])->whereNumber('id')->middleware('throttle:30,1')->name('ra.admin.hosting.update');
});
