<?php

use App\Http\Controllers\RaAppearanceController;
use Illuminate\Support\Facades\Route;

// POS Settings → Appearance. Every route returns 404 while ra_appearance.enabled is off.
Route::middleware('auth')->prefix('pos/settings/appearance')->name('ra.appearance.')->group(function () {
    Route::get('/', [RaAppearanceController::class, 'index'])->name('index');
    Route::post('/preview', [RaAppearanceController::class, 'preview'])->name('preview');
    Route::post('/mine', [RaAppearanceController::class, 'saveMine'])->name('mine');
    Route::post('/mine/reset', [RaAppearanceController::class, 'resetMine'])->name('mine.reset');
    Route::post('/shop', [RaAppearanceController::class, 'saveShop'])->name('shop');
    Route::post('/shop/reset', [RaAppearanceController::class, 'resetShop'])->name('shop.reset');
    Route::get('/match-logo', [RaAppearanceController::class, 'matchLogo'])->name('logo');
    Route::post('/editors', [RaAppearanceController::class, 'editors'])->name('editors');
});
