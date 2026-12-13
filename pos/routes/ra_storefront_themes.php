<?php

use App\Http\Controllers\RaStorefrontThemesController as T;
use Illuminate\Support\Facades\Route;

// POS Admin → Website Management → Themes. 404 while ra_storefront_themes.enabled is off; owner only.
Route::middleware('auth')->prefix('pos/website/themes')->group(function () {
    Route::get('/', [T::class, 'index'])->name('ra.website.themes');
    Route::post('/choose', [T::class, 'choose'])->name('ra.website.themes.choose');
    Route::post('/publish', [T::class, 'publish'])->name('ra.website.themes.publish');
    Route::post('/unpublish', [T::class, 'unpublish'])->name('ra.website.themes.unpublish');
    Route::prefix('preview-api')->group(function () {
        Route::get('/shop-catalogue.php', [T::class, 'previewCatalogue']);
        Route::get('/shop-postcode.php', [T::class, 'previewPostcode'])->middleware('throttle:30,1');
        Route::get('/retail-account.js', [T::class, 'previewAccountScript']);
        Route::match(['get', 'post'], '/shop-request.php', [T::class, 'previewBlocked']);
        Route::match(['get', 'post'], '/repair-quotations', [T::class, 'previewBlocked']);
    });
    Route::get('/{slug}/{version}/preview', [T::class, 'preview'])
        ->where(['slug' => '[a-z0-9][a-z0-9-]{1,58}', 'version' => '\d{1,3}\.\d{1,3}\.\d{1,3}'])->name('ra.website.themes.preview');
});
