<?php

use App\Http\Controllers\RaRepairAftercareController as C;
use Illuminate\Support\Facades\Route;

// Competitor gaps batch 3 (15 Dec 2026). Each feature is behind an RA_* switch that is off by default.
Route::middleware('auth')->group(function () {
    Route::get('/pos/repairs/{id}/aftercare', [C::class, 'show'])->whereNumber('id')->name('ra.aftercare.repair');
    Route::post('/pos/repairs/{id}/aftercare/passcode', [C::class, 'passcode'])->whereNumber('id')->name('ra.aftercare.passcode');
    Route::post('/pos/repairs/{id}/aftercare/passcode/show', [C::class, 'reveal'])->whereNumber('id')->middleware('throttle:20,1')->name('ra.aftercare.reveal');
    Route::get('/pos/repairs/{id}/forms/{template}', [C::class, 'form'])->whereNumber(['id', 'template'])->name('ra.aftercare.form');
    Route::post('/pos/repairs/{id}/forms/{template}', [C::class, 'accept'])->whereNumber(['id', 'template'])->name('ra.aftercare.accept');
    Route::post('/pos/repairs/{id}/aftercare/reviews', [C::class, 'reviewPreference'])->whereNumber('id')->name('ra.aftercare.review-pref');
    Route::match(['get', 'post'], '/pos/repair-forms', [C::class, 'templates'])->name('ra.aftercare.templates');
    Route::match(['get', 'post'], '/pos/reviews', [C::class, 'reviews'])->name('ra.aftercare.reviews');
});

Route::match(['get', 'post'], '/pos/c/reviews/stop/{customer}', [C::class, 'optOut'])->whereNumber('customer')
    ->middleware('throttle:20,1')->name('ra.public.reviews.opt-out');
