<?php

use App\Http\Controllers\{RaGrowAdminController as A, RaGrowController as C, RaTradeJoinController as T};
use Illuminate\Support\Facades\Route;

// Six ideas from the owner's call (27 Dec 2026). Each address answers 404 for a shop its switch in config/ra_grow.php does not name.
Route::middleware('auth')->controller(C::class)->group(function () {
    Route::get('/pos/academy', 'academy')->name('ra.academy');
    Route::post('/pos/academy', 'saveLesson')->middleware('throttle:30,1,ra-academy')->name('ra.academy.save');
    Route::get('/pos/academy/{id}', 'lesson')->whereNumber('id')->name('ra.academy.lesson');
    Route::post('/pos/academy/{id}/done', 'done')->whereNumber('id')->middleware('throttle:60,1,ra-academy-done')->name('ra.academy.done');
    Route::delete('/pos/academy/{id}', 'deleteLesson')->whereNumber('id')->middleware('throttle:30,1,ra-academy')->name('ra.academy.delete');

    Route::get('/pos/website-address', 'domain')->name('ra.domain');
    Route::post('/pos/website-address', 'saveDomain')->middleware('throttle:20,1,ra-domain')->name('ra.domain.save');
    Route::post('/pos/website-address/later', 'laterDomain')->middleware('throttle:30,1,ra-domain-later')->name('ra.domain.later');

    Route::get('/pos/seo/work', 'seo')->name('ra.seo.work');
    Route::post('/pos/seo/work/{id}/undo', 'seoUndo')->whereNumber('id')->middleware('throttle:30,1,ra-seo-undo')->name('ra.seo.work.undo');

    Route::post('/pos/videos/{id}/offer', 'offerVideo')->whereNumber('id')->middleware('throttle:300,1,ra-video-offer')->name('ra.videos.offer');
    Route::get('/pos/videos/store/{id}', 'storeClip')->whereNumber('id')->middleware('throttle:120,1,ra-video-store')->name('ra.videos.store');
    Route::post('/pos/videos/store/{id}/used', 'storeUsed')->whereNumber('id')->middleware('throttle:30,1,ra-video-used')->name('ra.videos.store.used');
    Route::delete('/pos/videos/store/{id}', 'storeDown')->whereNumber('id')->middleware('throttle:30,1,ra-video-down')->name('ra.videos.store.down');
});
Route::middleware('auth')->controller(T::class)->group(function () {
    Route::get('/pos/trade-signups', 'index')->name('ra.trade-signups');
    Route::post('/pos/trade-signups', 'settings')->middleware('throttle:30,1,ra-trade-join')->name('ra.trade-signups.settings');
    Route::post('/pos/trade-signups/{id}', 'decide')->whereNumber('id')->middleware('throttle:60,1,ra-trade-decide')->name('ra.trade-signups.decide');
});
// On the shop's own website address, so the shop comes from the address and never from what is typed.
Route::controller(T::class)->group(function () {
    Route::get('/storefront/account/trade-join', 'form')->middleware('throttle:60,1,ra-trade-form');
    Route::post('/storefront/account/trade-join', 'join')->middleware('throttle:6,10,ra-trade-send');
});
Route::middleware('auth')->controller(A::class)->group(function () {
    Route::get('/admin/shop-growth', 'index')->name('ra.admin.grow');
    Route::post('/admin/shop-growth/domain/{id}', 'domain')->whereNumber('id')->name('ra.admin.grow.domain');
    Route::post('/admin/shop-growth/seo', 'seo')->name('ra.admin.grow.seo');
    Route::get('/admin/shop-growth/video/{id}', 'clip')->whereNumber('id')->name('ra.admin.grow.clip');
    Route::post('/admin/shop-growth/video/{id}', 'video')->whereNumber('id')->name('ra.admin.grow.video');
    Route::get('/admin/academy', 'academy')->name('ra.admin.academy');
    Route::post('/admin/academy', 'saveLesson')->name('ra.admin.academy.save');
});
