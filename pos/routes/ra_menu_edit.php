<?php
// Owner, 18 Dec 2026: "Edit menu" on the starter sidebar. Owners only; RA_MENU_EDIT_ENABLED=false turns it off.
use App\Http\Controllers\RaMenuEditController as M;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:60,1'])->prefix('pos/menu')->group(function () {
    Route::post('/order', [M::class, 'order'])->name('ra.menu.order');
    Route::post('/off', [M::class, 'off'])->name('ra.menu.off');
    Route::post('/show', [M::class, 'show'])->name('ra.menu.show');
    Route::post('/reset', [M::class, 'reset'])->name('ra.menu.reset');
});
