<?php

use App\Http\Controllers\RaMarketingController as M;
use Illuminate\Support\Facades\Route;

// Marketing Studio (competitor gaps batch 2). Every screen refuses while RA_MARKETING_ENABLED is off.
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/pos/marketing', [M::class, 'index'])->name('ra.marketing');
    Route::get('/pos/marketing/connect/{platform}', [M::class, 'connect'])->where('platform', 'google_ads|facebook|instagram|tiktok')->middleware('throttle:10,1')->name('ra.marketing.connect');
    Route::get('/pos/marketing/oauth/{group}/callback', [M::class, 'callback'])->where('group', 'google_ads|meta|tiktok')->middleware('throttle:10,1')->name('ra.marketing.callback');
    Route::post('/pos/marketing/disconnect/{platform}', [M::class, 'disconnect'])->where('platform', 'google_ads|facebook|instagram|tiktok')->name('ra.marketing.disconnect');
    Route::post('/pos/marketing/ads/sync', [M::class, 'syncAds'])->middleware('throttle:6,1')->name('ra.marketing.ads.sync');
    Route::match(['get', 'post'], '/pos/marketing/listings', [M::class, 'listings'])->middleware('throttle:30,1')->name('ra.marketing.listings');
    Route::match(['get', 'post'], '/pos/marketing/designs', [M::class, 'designs'])->middleware('throttle:30,1')->name('ra.marketing.designs');
    Route::get('/pos/marketing/designs/{id}/file', [M::class, 'designFile'])->whereNumber('id')->name('ra.marketing.design.file');
    Route::match(['get', 'post'], '/pos/marketing/posts', [M::class, 'posts'])->middleware('throttle:30,1')->name('ra.marketing.posts');
    Route::post('/pos/marketing/posts/{id}/decide', [M::class, 'decide'])->whereNumber('id')->name('ra.marketing.posts.decide');
    Route::get('/admin/marketing', [M::class, 'adminIndex'])->name('ra.admin.marketing');
    Route::post('/admin/marketing/products', [M::class, 'adminProduct'])->name('ra.admin.marketing.product');
    Route::post('/admin/marketing/credits', [M::class, 'adminCredit'])->name('ra.admin.marketing.credit');
});

Route::middleware(['web', 'signed', 'throttle:60,1'])->get('/pos/c/marketing/media/{job}', [M::class, 'publicMedia'])->whereNumber('job')->name('ra.public.marketing.media');
