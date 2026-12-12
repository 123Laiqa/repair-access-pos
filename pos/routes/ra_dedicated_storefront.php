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
});

require __DIR__.'/ra_storefront_page_copy.php';

Route::middleware('auth')->controller(\App\Http\Controllers\RaPublicContactSettingsController::class)->group(function () {
    Route::get('/pos/website/public-contact', 'index')->name('ra.website.public-contact');
    Route::put('/pos/website/public-contact', 'update')->name('ra.website.public-contact.update');
});
