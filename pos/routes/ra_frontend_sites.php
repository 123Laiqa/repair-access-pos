<?php

use App\Http\Controllers\RaFrontendSiteController as F;
use Illuminate\Support\Facades\Route;

// Super admin: shop-branded POS addresses (controller rechecks the role).
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/admin/frontend-sites', [F::class, 'index'])->name('ra.admin.frontend');
    Route::post('/admin/frontend-sites', [F::class, 'store'])->middleware('throttle:20,1')->name('ra.admin.frontend.store');
    Route::post('/admin/frontend-sites/{id}', [F::class, 'update'])->whereNumber('id')->middleware('throttle:30,1')->name('ra.admin.frontend.update');
    Route::get('/admin/frontend-sites/{id}/package', [F::class, 'package'])->whereNumber('id')->middleware('throttle:20,1')->name('ra.admin.frontend.package');
});
