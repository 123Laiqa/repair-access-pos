<?php

use App\Http\Controllers\RaShopDashboardController as C;
use Illuminate\Support\Facades\Route;

// Dashboard, targets and business figures (shop-dashboard switch, off by default). Owners and managers.
Route::middleware(['auth', 'throttle:90,1,ra-shop-dashboard'])->group(function () {
    Route::get('/pos/dashboard', [C::class, 'show'])->name('ra.dashboard');
    Route::post('/pos/dashboard/layout', [C::class, 'layout'])->name('ra.dashboard.layout');
    Route::get('/pos/dashboard/targets', [C::class, 'targets'])->name('ra.dashboard.targets');
    Route::post('/pos/dashboard/targets', [C::class, 'saveTargets'])->name('ra.dashboard.targets.save');
    Route::get('/pos/dashboard/business', [C::class, 'business'])->name('ra.dashboard.business');
});
