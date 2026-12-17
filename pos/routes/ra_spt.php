<?php
// SPT Manchester app dashboard under App Management. Read-only GET routes only. Flag: RA_SPT_DASHBOARD_ENABLED (off).
use App\Http\Controllers\RaSptDashboardController as S;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:120,1'])->prefix('pos/app-management/spt')->group(function () {
    Route::get('/', [S::class, 'show'])->name('ra.spt');
    Route::get('/{page}', [S::class, 'show'])->where('page', '[a-z-]+')->name('ra.spt.page');
});
