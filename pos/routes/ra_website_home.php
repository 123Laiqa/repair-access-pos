<?php

use App\Http\Controllers\RaWebsiteHomeController as H;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/pos/website/home-content', [H::class, 'index'])->name('ra.website.home-content');
    Route::put('/pos/website/home-content/page/{channel}', [H::class, 'saveChannel'])->whereIn('channel', ['repair', 'buy', 'sell', 'accessories'])->name('ra.website.home-content.channel');
    Route::put('/pos/website/home-content/repair-options', [H::class, 'saveRepair'])->name('ra.website.home-content.repair');
    Route::put('/pos/website/home-content/repair-payment', [H::class, 'saveKlarna'])->name('ra.website.home-content.klarna');
});

// Staging-only storefront preview (404 unless RA_STOREFRONT_PREVIEW_ENABLED).
Route::prefix('/storefront-preview/{token}')->where(['token' => '[0-9]{1,10}-[a-f0-9]{32}'])
    ->controller(\App\Http\Controllers\RaStorefrontPreviewController::class)->group(function () {
        Route::get('/', 'page')->name('ra.storefront-preview');
        Route::get('/assets/{file}', 'asset')->where('file', '[a-z0-9-]+\.(?:png|webp)');
        Route::get('/retail-account.js', 'accountScript');
        Route::get('/shop-catalogue.php', 'catalogue');
        // JSON-only, same-Origin checked in the controller (cross-site JSON needs a CORS preflight).
        Route::post('/shop-request.php', 'submit')->middleware('throttle:60,1')
            ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class]);
    });
