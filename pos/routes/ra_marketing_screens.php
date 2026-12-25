<?php

use App\Http\Controllers\RaMarketingScreensController as C;
use Illuminate\Support\Facades\Route;

// The marketing screens (approved 25 Dec 2026). Every address answers 404 for shops not in RA_MARKETING_SCREENS_SHOPS.
Route::middleware('auth')->controller(C::class)->group(function () {
    Route::get('/pos/marketing/summary', 'summary')->middleware('throttle:60,1,ra-mk')->name('ra.marketing.screens');
    Route::get('/pos/marketing/jobs/{channel}', 'jobs')->where('channel', '[a-z_]+')->middleware('throttle:60,1,ra-mk')->name('ra.marketing.screens.jobs');
    Route::get('/pos/marketing/channel/{channel}', 'channel')->where('channel', '[a-z_]+')->middleware('throttle:60,1,ra-mk')->name('ra.marketing.screens.channel');
    Route::post('/pos/marketing/review-answer', 'answerReview')->middleware('throttle:20,1,ra-mk-review')->name('ra.marketing.review');
    Route::post('/pos/marketing/places', 'addPlace')->middleware('throttle:30,1,ra-mk-save')->name('ra.marketing.places.add');
    Route::post('/pos/marketing/places/{id}', 'changePlace')->whereNumber('id')->middleware('throttle:60,1,ra-mk-save')->name('ra.marketing.places.change');
    Route::get('/pos/marketing/listing/{tab}/{site}', 'listing')->where(['tab' => 'national|local', 'site' => '[a-z0-9]+'])->middleware('throttle:120,1,ra-mk-list')->name('ra.marketing.listing');
    Route::post('/pos/marketing/listing/{tab}/{site}', 'saveListing')->where(['tab' => 'national|local', 'site' => '[a-z0-9]+'])->middleware('throttle:60,1,ra-mk-list-save')->name('ra.marketing.listing.save');
    Route::get('/pos/marketing/reminders', 'reminders')->middleware('throttle:60,1,ra-mk')->name('ra.marketing.reminders');
    Route::post('/pos/marketing/reminders', 'saveRules')->middleware('throttle:30,1,ra-mk-save')->name('ra.marketing.reminders.save');
    Route::post('/pos/marketing/reminders/suggestion', 'suggestion')->middleware('throttle:30,1,ra-mk-save')->name('ra.marketing.reminders.suggestion');
    Route::get('/pos/marketing/waiting', 'waiting')->middleware('throttle:60,1,ra-mk')->name('ra.marketing.waiting');
    Route::post('/pos/marketing/waiting', 'decide')->middleware('throttle:30,1,ra-mk-save')->name('ra.marketing.waiting.decide');
    // Outside /pos/marketing on purpose: staff who can't open Marketing still answer the question about their own jobs.
    Route::post('/pos/job-answers', 'answer')->middleware('throttle:60,1,ra-mk-answer')->name('ra.job-answers');
});
