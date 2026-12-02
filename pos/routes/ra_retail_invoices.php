<?php

use App\Http\Controllers\RaRetailInvoiceController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/pos/invoices', [RaRetailInvoiceController::class, 'index'])->name('ra.invoices.index');
    Route::get('/pos/invoices/{id}', [RaRetailInvoiceController::class, 'show'])->whereNumber('id')->name('ra.invoices.show');
});
