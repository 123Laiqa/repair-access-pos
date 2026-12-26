<?php

use App\Http\Controllers\RaDedicatedStorefrontController;
use Illuminate\Support\Facades\Route;

Route::controller(RaDedicatedStorefrontController::class)->group(function () {
    Route::get('/index.html', 'home');
    Route::get('/storefront-pos.html','home');
    Route::get('/{journey}', 'journey')->whereIn('journey', ['repair','buy','sell','accessories']);
    Route::get('/{journey}/index.html', 'journey')->whereIn('journey', ['repair','buy','sell','accessories']);
    Route::get('/shop-catalogue.php','catalogue');
    Route::get('/shop-postcode.php','postcode')->middleware('throttle:30,1');
    // Guest form posts carry no session token. The signed bridge (HMAC over host, method, path, client IP)
    // plus the exact same-origin Origin and JSON checks in submit() stand in for CSRF on this one route only.
    Route::post('/shop-request.php','submit')
        ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class]);
    Route::get('/retail-account.js','accountScript');
    Route::get('/shop-paid.php','paid')->middleware('throttle:30,1');
});

// SEO A1: crawlable pages for a shop's own website address (404 unless the shop has switched SEO on).
Route::controller(\App\Http\Controllers\RaSeoPublicController::class)->group(function () {
    Route::get('/robots.txt', 'robots');
    Route::get('/sitemap.xml', 'sitemap');
    Route::get('/{newsKey}.txt', 'newsKey')->where('newsKey', '[a-f0-9]{32}');
    foreach (['repairs', 'repairs/{brand}', 'repairs/{brand}/{model}', 'repairs/{brand}/{model}/{service}', 'branches', 'branches/{branch}', 'shop/{product}'] as $uri) {
        Route::get('/'.$uri, 'show')
            ->where(['brand' => '[a-z0-9-]+', 'model' => '[a-z0-9-]+', 'branch' => '[a-z0-9-]+', 'product' => '[a-z0-9-]+', 'service' => '[a-z0-9-]+']);
    }
});

require __DIR__.'/ra_storefront_page_copy.php';

Route::middleware('auth')->controller(\App\Http\Controllers\RaPublicContactSettingsController::class)->group(function () {
    Route::get('/pos/website/public-contact', 'index')->name('ra.website.public-contact');
    Route::put('/pos/website/public-contact', 'update')->name('ra.website.public-contact.update');
});
