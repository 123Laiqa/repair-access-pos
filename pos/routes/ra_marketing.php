<?php

use App\Http\Controllers\RaMarketingController as M;
use App\Http\Controllers\RaMarketingPlansController as P;
use Illuminate\Support\Facades\Route;

// Marketing Studio (competitor gaps batch 2). Every screen refuses while RA_MARKETING_ENABLED is off.
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/pos/marketing', [M::class, 'index'])->name('ra.marketing');
    Route::get('/pos/marketing/connect/{platform}', [M::class, 'connect'])->where('platform', 'google_ads|facebook|instagram|tiktok')->middleware('throttle:10,1')->name('ra.marketing.connect');
    Route::get('/pos/marketing/oauth/{group}/callback', [M::class, 'callback'])->where('group', 'google_ads|meta|tiktok')->middleware('throttle:10,1')->name('ra.marketing.callback');
    Route::post('/pos/marketing/disconnect/{platform}', [M::class, 'disconnect'])->where('platform', 'google_ads|facebook|instagram|tiktok')->name('ra.marketing.disconnect');
    Route::post('/pos/marketing/ads/sync', [M::class, 'syncAds'])->middleware('throttle:6,1')->name('ra.marketing.ads.sync');
    Route::post('/pos/marketing/ads/budget', [M::class, 'saveBudget'])->middleware('throttle:10,1')->name('ra.marketing.ads.budget');
    // Google Ads campaign maker (RA_GOOGLE_ADS_CAMPAIGNS). Owner only; nothing reaches Google before approval.
    Route::controller(\App\Http\Controllers\RaAdsCampaignsController::class)->prefix('pos/marketing/campaigns')->name('ra.marketing.campaigns')->group(function () {
        Route::get('/', 'index');
        Route::get('/new', 'form')->name('.form');
        Route::post('/', 'save')->middleware('throttle:30,1,ra-ads-campaigns')->name('.save');
        Route::post('/ideas', 'ideas')->middleware('throttle:10,1,ra-ads-ideas')->name('.ideas');
        Route::get('/{id}', 'show')->whereNumber('id')->name('.show');
        Route::post('/{id}/{action}', 'act')->whereNumber('id')->whereIn('action', ['approve', 'start', 'pause', 'budget', 'words', 'discard', 'delete'])->middleware('throttle:10,1,ra-ads-campaigns')->name('.act');
    });
    Route::match(['get', 'post'], '/pos/marketing/listings', [M::class, 'listings'])->middleware('throttle:30,1')->name('ra.marketing.listings');
    Route::match(['get', 'post'], '/pos/marketing/designs', [M::class, 'designs'])->middleware('throttle:30,1')->name('ra.marketing.designs');
    Route::get('/pos/marketing/designs/{id}/file', [M::class, 'designFile'])->whereNumber('id')->name('ra.marketing.design.file');
    Route::match(['get', 'post'], '/pos/marketing/posts', [M::class, 'posts'])->middleware('throttle:30,1')->name('ra.marketing.posts');
    Route::post('/pos/marketing/posts/{id}/decide', [M::class, 'decide'])->whereNumber('id')->name('ra.marketing.posts.decide');
    // Owner's list, 18 Dec 2026: plans and Studio chat (RA_MARKETING_PLANS_ENABLED, RA_MARKETING_STUDIO_CHAT).
    Route::get('/pos/marketing/plans', [P::class, 'plans'])->name('ra.marketing.plans');
    Route::post('/pos/marketing/plans', [P::class, 'choose'])->middleware('throttle:10,1')->name('ra.marketing.plans.choose');
    Route::get('/pos/marketing/studio/{id?}', [P::class, 'chat'])->whereNumber('id')->name('ra.marketing.chat');
    Route::post('/pos/marketing/studio', [P::class, 'send'])->middleware('throttle:30,1')->name('ra.marketing.chat.send');
    Route::get('/pos/marketing/google-ads', [P::class, 'adsSample'])->name('ra.marketing.ads-sample');
    Route::get('/admin/marketing/plans', [P::class, 'adminPlans'])->name('ra.admin.marketing.plans');
    Route::post('/admin/marketing/plans', [P::class, 'adminSavePlan'])->name('ra.admin.marketing.plans.save');
    Route::post('/admin/marketing/plan-requests/{id}', [P::class, 'adminDecide'])->whereNumber('id')->name('ra.admin.marketing.plans.decide');
    Route::post('/admin/marketing/ads-agency/{id}/review', [M::class, 'reviewAdsAgency'])->whereNumber('id')->name('ra.admin.marketing.ads-agency.review');
    Route::get('/admin/marketing', [M::class, 'adminIndex'])->name('ra.admin.marketing');
    Route::post('/admin/marketing/products', [M::class, 'adminProduct'])->name('ra.admin.marketing.product');
    Route::post('/admin/marketing/credits', [M::class, 'adminCredit'])->name('ra.admin.marketing.credit');
});

Route::middleware(['web', 'signed', 'throttle:60,1'])->get('/pos/c/marketing/media/{job}', [M::class, 'publicMedia'])->whereNumber('job')->name('ra.public.marketing.media');
