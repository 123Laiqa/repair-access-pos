<?php

use App\Http\Controllers\RaAllPagesController as C;
use Illuminate\Support\Facades\Route;

// Every page on one screen and a shop's own "how did they find us" list (all-pages switch, off by default); Super Admin's activity log.
Route::middleware(['auth', 'throttle:120,1,ra-all-pages'])->group(function () {
    Route::get('/pos/all-pages', [C::class, 'pages'])->name('ra.all-pages');
    Route::get('/pos/customers/sources', [C::class, 'sources'])->name('ra.customer-sources');
    Route::post('/pos/customers/sources', [C::class, 'addSource'])->name('ra.customer-sources.add');
    Route::post('/pos/customers/sources/{key}', [C::class, 'saveSource'])->where('key', '[a-z0-9_]{1,20}')->name('ra.customer-sources.save');
    Route::get('/admin/all-pages', [C::class, 'adminPages'])->name('ra.admin.all-pages');
    Route::get('/admin/activity', [C::class, 'activity'])->name('ra.admin.activity');
});
