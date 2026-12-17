<?php

use App\Http\Controllers\RaPaidOfflineController as P;
use Illuminate\Support\Facades\Route;

// Super Admin → Paid offline customers (owner's request, 17 Dec 2026).
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/admin/billing/paid-offline', [P::class, 'index'])->name('ra.admin.billing.offline');
    Route::post('/admin/billing/paid-offline', [P::class, 'add'])->name('ra.admin.billing.offline.add');
    Route::post('/admin/billing/paid-offline/{id}', [P::class, 'entry'])->whereNumber('id')->name('ra.admin.billing.offline.entry');
    Route::post('/admin/billing/paid-offline/shop', [P::class, 'shop'])->name('ra.admin.billing.offline.shop');
});
