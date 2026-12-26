<?php

use App\Http\Controllers\RaStarterMenusController as C;
use Illuminate\Support\Facades\Route;

// Starter menus for new shops (17 Dec brief, item 3). Behind RA_STARTER_MENUS, off by default.
Route::middleware('auth')->group(function () {
    Route::get('/pos/menu/{section}', [C::class, 'section'])->where('section', 'stock|trade|marketing|settings')->name('ra.starter.section');
    Route::post('/pos/menu/sidebar', [C::class, 'style'])->middleware('throttle:20,1')->name('ra.starter.style');
    Route::get('/pos/layouts', [\App\Http\Controllers\RaShopLayoutsController::class, 'index'])->name('ra.layouts');
    Route::post('/pos/layouts', [\App\Http\Controllers\RaShopLayoutsController::class, 'choose'])->middleware('throttle:20,1,layouts')->name('ra.layouts.choose');
    Route::post('/pos/layouts/back', [\App\Http\Controllers\RaShopLayoutsController::class, 'back'])->middleware('throttle:20,1,layouts')->name('ra.layouts.back');
    Route::post('/pos/layouts/try', [\App\Http\Controllers\RaShopLayoutsController::class, 'try'])->middleware('throttle:60,1,layouts-try')->name('ra.layouts.try');
});

// Open-licence fonts the POS layouts use. Nothing is loaded from another site.
Route::get('/pos/layout-font/{font}.woff2', [\App\Http\Controllers\RaShopLayoutsController::class, 'font'])->where('font', '[a-z0-9-]+')->name('ra.layouts.font');
