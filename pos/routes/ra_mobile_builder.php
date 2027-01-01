<?php

use App\Http\Controllers\RaAppBuilderController as Builder;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:60,1'])->prefix('pos/mobile-builder')->name('ra.builder.')->group(function () {
    Route::get('/', [Builder::class, 'index'])->name('index');
    Route::post('/request', [Builder::class, 'requestHost'])->name('request');
    Route::post('/draft', [Builder::class, 'draft'])->name('draft');
    Route::post('/launch', [Builder::class, 'launch'])->name('launch');
    Route::post('/review', [Builder::class, 'review'])->name('review');
});
Route::match(['GET', 'POST'], '/app-preview', [Builder::class, 'preview'])->middleware('throttle:60,1');
