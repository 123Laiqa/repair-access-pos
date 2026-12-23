<?php

use App\Http\Controllers\RaCustomerGroupsController as G;
use App\Http\Controllers\RaInvoiceToolsController as I;
use App\Http\Controllers\RaRepeatBillsController as B;
use App\Http\Controllers\RaStoreCreditController as S;
use Illuminate\Support\Facades\Route;

// Customer groups, own payment methods and invoice export, store credit and repeat bills. Each has its own switch, off by default.
Route::middleware(['auth', 'throttle:120,1,ra-customer-tools'])->group(function () {
    Route::get('/pos/customer-groups', [G::class, 'index'])->name('ra.customer-groups');
    Route::post('/pos/customer-groups', [G::class, 'save'])->name('ra.customer-groups.save');
    Route::post('/pos/customer-groups/assign', [G::class, 'assign'])->name('ra.customer-groups.assign');
    Route::get('/pos/customer-groups/export', [G::class, 'export'])->middleware('throttle:10,1,ra-customer-export')->name('ra.customer-groups.export');
    Route::get('/pos/customer-groups/{id}', [G::class, 'index'])->whereNumber('id')->name('ra.customer-groups.edit');
    Route::post('/pos/customer-groups/{id}', [G::class, 'save'])->whereNumber('id')->name('ra.customer-groups.update');

    Route::get('/pos/payment-methods', [I::class, 'methods'])->name('ra.payment-methods');
    Route::post('/pos/payment-methods', [I::class, 'saveMethod'])->name('ra.payment-methods.save');
    Route::post('/pos/payment-methods/{id}', [I::class, 'saveMethod'])->whereNumber('id')->name('ra.payment-methods.update');
    Route::get('/pos/invoices-export', [I::class, 'export'])->middleware('throttle:10,1,ra-invoice-export')->name('ra.invoices.export');

    Route::get('/pos/store-credit', [S::class, 'index'])->name('ra.store-credit');
    Route::get('/pos/store-credit/balance', [S::class, 'balance'])->name('ra.store-credit.balance');
    Route::get('/pos/store-credit/{customer}', [S::class, 'show'])->whereNumber('customer')->name('ra.store-credit.show');
    Route::post('/pos/store-credit/{customer}', [S::class, 'change'])->whereNumber('customer')->name('ra.store-credit.change');

    Route::get('/pos/repeat-bills', [B::class, 'index'])->name('ra.repeat-bills');
    Route::get('/pos/repeat-bills/new', [B::class, 'form'])->name('ra.repeat-bills.new');
    Route::post('/pos/repeat-bills', [B::class, 'store'])->name('ra.repeat-bills.store');
    Route::post('/pos/repeat-bills/{id}/active', [B::class, 'active'])->whereNumber('id')->name('ra.repeat-bills.active');
    Route::post('/pos/repeat-bills/due/{run}/take', [B::class, 'take'])->whereNumber('run')->name('ra.repeat-bills.take');
    Route::post('/pos/repeat-bills/due/{run}/skip', [B::class, 'skip'])->whereNumber('run')->name('ra.repeat-bills.skip');
});
