<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\FinancialTestAdminController;

Route::middleware('auth')->group(function () {
    Route::get('/admin/financial-test-applications',
        [FinancialTestAdminController::class, 'index']
    )->name('ra.admin.financial_test');

    Route::patch('/admin/financial-test-applications/{shopId}',
        [FinancialTestAdminController::class, 'review']
    )->whereNumber('shopId')->name('ra.admin.financial_test.review');
});
