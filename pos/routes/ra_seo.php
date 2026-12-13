<?php

use App\Http\Controllers\RaSeoSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('pos/seo')->name('ra.seo.')->group(function () {
    Route::get('/', [RaSeoSettingsController::class, 'index'])->name('index');
    Route::post('/', [RaSeoSettingsController::class, 'update'])->name('update');
    Route::post('/page', [RaSeoSettingsController::class, 'override'])->name('override');
});
