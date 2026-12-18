<?php

use App\Http\Controllers\RaAccessoriesThemeController;
use Illuminate\Support\Facades\Route;

// Accessories theme (18 Dec 2026). Every route 404s while RA_ACCESSORIES_THEME_ENABLED is off.
Route::middleware('auth')->controller(RaAccessoriesThemeController::class)->group(function () {
    Route::get('/pos/website/accessories-theme', 'index')->name('ra.accessories-theme');
    Route::post('/pos/website/accessories-theme/mode', 'mode')->middleware('throttle:30,1')->name('ra.accessories-theme.mode');
    Route::post('/pos/website/accessories-theme/settings', 'settings')->middleware('throttle:30,1')->name('ra.accessories-theme.settings');
    Route::post('/pos/website/accessories-theme/promos', 'promo')->middleware('throttle:30,1')->name('ra.accessories-theme.promo');
    Route::post('/pos/website/accessories-theme/promos/{promo}/website', 'promoWebsite')->whereNumber('promo')->middleware('throttle:60,1')->name('ra.accessories-theme.promo-website');
});

// Website basket promo check. Under storefront/account/ so the shop's own address (and the signed website bridge) routes it
// to the shop, the same way as the trade account endpoints.
Route::middleware([\App\Http\Middleware\ResolveRegisteredStorefrontDomain::class])
    ->post('/storefront/account/promo', [RaAccessoriesThemeController::class, 'check'])->middleware('throttle:20,1,accessories-promo');
