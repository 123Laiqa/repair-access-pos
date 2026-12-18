<?php

use App\Http\Controllers\RaShopDeliveryController as D;
use Illuminate\Support\Facades\Route;

// Super Admin → Shop delivery and trial start (owner's request, 18 Dec 2026).
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/admin/billing/delivery', [D::class, 'index'])->name('ra.admin.billing.delivery');
    Route::post('/admin/billing/delivery/{shop}/delivered', [D::class, 'delivered'])->whereNumber('shop')->name('ra.admin.billing.delivery.delivered');
    Route::post('/admin/billing/delivery/{shop}/hold', [D::class, 'hold'])->whereNumber('shop')->name('ra.admin.billing.delivery.hold');
});
