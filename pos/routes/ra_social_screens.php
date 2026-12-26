<?php

use App\Http\Controllers\RaSocialScreensController as C;
use Illuminate\Support\Facades\Route;

// Eva's social screens (approved 26 Dec 2026). Every address answers 404 for shops not in RA_SOCIAL_SCREENS_SHOPS.
Route::middleware('auth')->controller(C::class)->group(function () {
    Route::prefix('/pos/marketing')->group(function () {
        Route::get('/week', 'week')->middleware('throttle:60,1,ra-soc')->name('ra.social.week');
        Route::post('/week/add', 'weekAdd')->middleware('throttle:30,1,ra-soc-save')->name('ra.social.week.add');
        Route::post('/week/{id}', 'weekDo')->whereNumber('id')->middleware('throttle:60,1,ra-soc-save')->name('ra.social.week.do');
        Route::post('/week/{id}/save', 'weekSave')->whereNumber('id')->middleware('throttle:30,1,ra-soc-save')->name('ra.social.week.save');
        Route::post('/week/{id}/photo', 'weekPhoto')->whereNumber('id')->middleware('throttle:20,1,ra-soc-photo')->name('ra.social.week.photo');
        Route::get('/week/{id}/picture', 'picture')->whereNumber('id')->middleware('throttle:240,1,ra-soc-pic')->name('ra.social.week.picture');
        Route::get('/ideas', 'ideas')->middleware('throttle:60,1,ra-soc')->name('ra.social.ideas');
        Route::post('/ideas/pass', 'ideaPass')->middleware('throttle:60,1,ra-soc-save')->name('ra.social.ideas.pass');
        Route::get('/shops', 'watch')->middleware('throttle:60,1,ra-soc')->name('ra.social.watch');
        Route::post('/shops', 'watchAdd')->middleware('throttle:30,1,ra-soc-save')->name('ra.social.watch.add');
        Route::post('/shops/{id}', 'watchDo')->whereNumber('id')->middleware('throttle:60,1,ra-soc-save')->name('ra.social.watch.do');
        Route::get('/buyers', 'buyers')->middleware('throttle:60,1,ra-soc')->name('ra.social.buyers');
        Route::post('/buyers/{id}', 'buyerDo')->whereNumber('id')->middleware('throttle:30,1,ra-soc-reply')->name('ra.social.buyers.do');
        Route::post('/buyers/{id}/book', 'buyerBook')->whereNumber('id')->middleware('throttle:20,1,ra-soc-reply')->name('ra.social.buyers.book');
    });
    // Super Admin, Research. Behind RA_SHOPS_TO_WATCH.
    Route::prefix('/admin/research/shops-to-watch')->group(function () {
        Route::get('/', 'admins')->middleware('throttle:60,1,ra-watch')->name('ra.admin.watch');
        Route::post('/', 'adminAdd')->middleware('throttle:30,1,ra-watch-save')->name('ra.admin.watch.add');
        Route::post('/settings', 'adminSettings')->middleware('throttle:20,1,ra-watch-save')->name('ra.admin.watch.settings');
        Route::post('/{id}', 'adminDo')->whereNumber('id')->middleware('throttle:120,1,ra-watch-save')->name('ra.admin.watch.do');
    });
});
