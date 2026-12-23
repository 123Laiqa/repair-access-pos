<?php

use App\Http\Controllers\RaExpensesController as E;
use App\Http\Controllers\RaShopReportsController as C;
use Illuminate\Support\Facades\Route;

// Detailed reports (shop-reports switch) and expenses (expenses switch). Both off by default; owners and managers.
Route::middleware(['auth', 'throttle:90,1,ra-shop-reports'])->group(function () {
    Route::get('/pos/reports/all', [C::class, 'index'])->name('ra.reports.all');
    Route::get('/pos/reports/view/{report}', [C::class, 'show'])->name('ra.reports.view');
    Route::post('/pos/reports/view/{report}/star', [C::class, 'star'])->name('ra.reports.star');
    Route::get('/pos/expenses', [E::class, 'index'])->name('ra.expenses');
    Route::post('/pos/expenses', [E::class, 'add'])->name('ra.expenses.add');
    Route::delete('/pos/expenses/{expense}', [E::class, 'remove'])->whereNumber('expense')->name('ra.expenses.remove');
    Route::post('/pos/expenses/categories/{category?}', [E::class, 'category'])->whereNumber('category')->name('ra.expenses.category');
});
