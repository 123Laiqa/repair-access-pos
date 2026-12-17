<?php

use App\Http\Controllers\RaLegalController as L;
use Illuminate\Support\Facades\Route;

// Terms of service and Privacy policy, public (owner's request, 17 Dec 2026). Served on both portal addresses.
Route::middleware(['web'])->group(function () {
    Route::get('/terms', [L::class, 'terms'])->name('ra.legal.terms');
    Route::get('/privacy', [L::class, 'privacy'])->name('ra.legal.privacy');
});

// Super Admin → Company & legal details: the business those pages name.
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/admin/company-details', [L::class, 'edit'])->name('ra.admin.company');
    Route::post('/admin/company-details', [L::class, 'update'])->name('ra.admin.company.update');
});
