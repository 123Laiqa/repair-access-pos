<?php

use App\Http\Controllers\RaGbpConnectController;
use App\Http\Controllers\RaGbpController;
use App\Http\Controllers\RaGbpPostsController;
use App\Http\Controllers\RaSeoListingsController;
use App\Http\Controllers\RaSeoMediaController;
use App\Http\Controllers\RaSeoReportController;
use App\Http\Controllers\RaSeoSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('pos/seo')->name('ra.seo.')->group(function () {
    Route::get('/', [RaSeoSettingsController::class, 'index'])->name('index');
    Route::post('/', [RaSeoSettingsController::class, 'update'])->name('update');
    Route::post('/page', [RaSeoSettingsController::class, 'override'])->name('override');
    Route::get('/google', [RaGbpController::class, 'index'])->name('google');
    Route::post('/google/profile', [RaGbpController::class, 'saveProfile'])->name('google.profile');
    Route::post('/google/photos', [RaGbpController::class, 'savePhotos'])->name('google.photos');
    Route::post('/google/hours', [RaGbpController::class, 'addHours'])->name('google.hours');
    Route::post('/google/hours/remove', [RaGbpController::class, 'removeHours'])->name('google.hours.remove');
    Route::post('/google/recommendation', [RaGbpController::class, 'applyRecommendation'])->name('google.recommendation');
    Route::get('/posts', [RaGbpPostsController::class, 'index'])->name('posts');
    Route::post('/posts/promotion', [RaGbpPostsController::class, 'promote'])->name('posts.promote');
    Route::post('/posts/post', [RaGbpPostsController::class, 'post'])->name('posts.post');
    Route::post('/posts/{what}/{id}/decide', [RaGbpPostsController::class, 'decide'])->where('what', 'promotion|post')->whereNumber('id')->name('posts.decide');
    Route::get('/media', [RaSeoMediaController::class, 'index'])->name('media');
    Route::post('/media', [RaSeoMediaController::class, 'upload'])->name('media.upload');
    Route::get('/media/{media}', [RaSeoMediaController::class, 'show'])->whereNumber('media')->name('media.show');
    Route::post('/media/{media}/decide', [RaSeoMediaController::class, 'decide'])->whereNumber('media')->name('media.decide');
    Route::post('/media/{media}/withdraw', [RaSeoMediaController::class, 'withdraw'])->whereNumber('media')->name('media.withdraw');
    Route::get('/insights', [\App\Http\Controllers\RaGoogleInsightsController::class, 'index'])->name('insights');
    Route::post('/insights/connect', [\App\Http\Controllers\RaGoogleInsightsController::class, 'connect'])->middleware('throttle:10,1')->name('insights.connect');
    Route::get('/insights/callback', [\App\Http\Controllers\RaGoogleInsightsController::class, 'callback'])->middleware('throttle:20,1')->name('insights.callback');
    Route::post('/insights/choose', [\App\Http\Controllers\RaGoogleInsightsController::class, 'choose'])->middleware('throttle:20,1')->name('insights.choose');
    Route::post('/insights/disconnect', [\App\Http\Controllers\RaGoogleInsightsController::class, 'disconnect'])->name('insights.disconnect');
    Route::get('/photos', [\App\Http\Controllers\RaCataloguePhotosController::class, 'index'])->name('photos');
    Route::post('/photos', [\App\Http\Controllers\RaCataloguePhotosController::class, 'store'])->middleware('throttle:60,1')->name('photos.add');
    Route::post('/photos/{photo}/remove', [\App\Http\Controllers\RaCataloguePhotosController::class, 'destroy'])->whereNumber('photo')->middleware('throttle:60,1')->name('photos.remove');
    Route::controller(\App\Http\Controllers\RaWebsiteChecksController::class)->group(function () { // RA_WEBSITE_CHECKS_SHOPS
        Route::get('/speed', 'index')->name('speed');
        Route::post('/speed', 'check')->middleware('throttle:10,1,ra-website-speed')->name('speed.check');
        Route::post('/speed/news', 'news')->middleware('throttle:20,1,ra-website-news')->name('speed.news');
    });
    Route::get('/report', [RaSeoReportController::class, 'index'])->name('report');
    Route::get('/listings', [RaSeoListingsController::class, 'index'])->name('listings');
    Route::post('/listings', [RaSeoListingsController::class, 'save'])->name('listings.save');
    Route::post('/listings/{listing}/remove', [RaSeoListingsController::class, 'destroy'])->whereNumber('listing')->name('listings.remove');
    Route::get('/google-kit', [RaSeoListingsController::class, 'kit'])->name('kit');
    Route::get('/google-kit/{list}.csv', [RaSeoListingsController::class, 'kitCsv'])->where('list', 'services|products')->name('kit.csv');
    // Part B: Google connection. 404 while ra_gbp.api_enabled is off.
    Route::get('/google/connect', [RaGbpConnectController::class, 'connect'])->name('google.connect');
    Route::get('/google/oauth/callback', [RaGbpConnectController::class, 'callback'])->name('google.oauth.callback');
    Route::post('/google/disconnect', [RaGbpConnectController::class, 'disconnect'])->name('google.disconnect');
    Route::get('/google/locations', [RaGbpConnectController::class, 'locations'])->name('google.locations');
    Route::post('/google/link', [RaGbpConnectController::class, 'link'])->name('google.link');
    Route::post('/google/send', [RaGbpConnectController::class, 'send'])->name('google.send');
    Route::post('/google/changes/{change}', [RaGbpController::class, 'decide'])->whereNumber('change')->name('google.decide');
});
