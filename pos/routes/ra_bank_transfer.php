<?php

use App\Http\Controllers\RaBankTransferController as B;
use Illuminate\Support\Facades\Route;

// Bank transfer for Eva top-ups and Repair Agent plans (RA_BANK_TRANSFER_SHOPS, off by default). /pos/billing is never in the phone app.
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/pos/billing/bank', [B::class, 'index'])->name('ra.billing.bank');
    Route::post('/pos/billing/bank', [B::class, 'pay'])->middleware('throttle:10,1')->name('ra.billing.bank.pay');
    Route::get('/pos/billing/bank/{id}', [B::class, 'show'])->whereNumber('id')->name('ra.billing.bank.show');
    Route::post('/pos/billing/bank/{id}/cancel', [B::class, 'cancel'])->whereNumber('id')->middleware('throttle:10,1')->name('ra.billing.bank.cancel');
    Route::get('/admin/billing/bank', [B::class, 'admin'])->name('ra.admin.billing.bank');
    Route::post('/admin/billing/bank/{id}', [B::class, 'decide'])->whereNumber('id')->name('ra.admin.billing.bank.decide');
    Route::get('/admin/billing/bank/{id}/picture/{picture}', [B::class, 'picture'])->whereNumber(['id', 'picture'])->name('ra.admin.billing.bank.picture');
    Route::get('/admin/billing/bank/setup', [B::class, 'setup'])->name('ra.admin.billing.bank.setup');
    Route::post('/admin/billing/bank/setup/details', [B::class, 'details'])->middleware('throttle:10,1')->name('ra.admin.billing.bank.details');
    Route::post('/admin/billing/bank/setup/top-ups', [B::class, 'pack'])->name('ra.admin.billing.bank.pack');
});

// The CRM's Bank payments page: signed server calls, 404 until RA_BANK_TRANSFER_CRM is on.
Route::prefix('/api/v1/bank-payments')->middleware('throttle:120,1')->controller(B::class)->group(function () {
    Route::get('/', 'crmIndex');
    Route::get('/{id}/picture/{picture}', 'crmPicture')->whereNumber(['id', 'picture']);
    Route::post('/{id}', 'crmDecide')->whereNumber('id');
});
