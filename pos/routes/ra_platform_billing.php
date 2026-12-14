<?php

use App\Http\Controllers\RaPlatformBillingController as B;
use Illuminate\Support\Facades\Route;

// Super Admin commissions & billing (platform Stripe), and the shop owner's billing page.
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/admin/billing', [B::class, 'index'])->name('ra.admin.billing');
    Route::post('/admin/billing/stripe', [B::class, 'saveStripe'])->name('ra.admin.billing.stripe');
    Route::post('/admin/billing/stripe/check', [B::class, 'check'])->middleware('throttle:6,1')->name('ra.admin.billing.check');
    Route::post('/admin/billing/vat', [B::class, 'saveVat'])->name('ra.admin.billing.vat');
    Route::post('/admin/billing/rules', [B::class, 'saveRule'])->name('ra.admin.billing.rules');
    Route::post('/admin/billing/charges', [B::class, 'accrue'])->middleware('throttle:10,1')->name('ra.admin.billing.accrue');
    Route::post('/admin/billing/charges/{id}/waive', [B::class, 'waive'])->whereNumber('id')->name('ra.admin.billing.waive');
    Route::get('/pos/billing', [B::class, 'shopIndex'])->name('ra.billing');
    Route::post('/pos/billing/{id}/pay', [B::class, 'pay'])->whereNumber('id')->middleware('throttle:10,1')->name('ra.billing.pay');
});
