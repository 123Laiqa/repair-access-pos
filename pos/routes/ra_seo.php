<?php

use App\Http\Controllers\RaGbpController;
use App\Http\Controllers\RaSeoListingsController;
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
    Route::get('/listings', [RaSeoListingsController::class, 'index'])->name('listings');
    Route::post('/listings', [RaSeoListingsController::class, 'save'])->name('listings.save');
    Route::post('/listings/{listing}/remove', [RaSeoListingsController::class, 'destroy'])->whereNumber('listing')->name('listings.remove');
    Route::get('/google-kit', [RaSeoListingsController::class, 'kit'])->name('kit');
    Route::get('/google-kit/{list}.csv', [RaSeoListingsController::class, 'kitCsv'])->where('list', 'services|products')->name('kit.csv');
    Route::post('/google/changes/{change}', [RaGbpController::class, 'decide'])->whereNumber('change')->name('google.decide');
});
