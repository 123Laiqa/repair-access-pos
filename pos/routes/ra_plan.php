<?php

use App\Http\Controllers\RaPlanController as P;
use Illuminate\Support\Facades\Route;

// POS → Settings → Plan and billing (shop owner only). 404 for shops without a self-service plan.
Route::middleware('auth')->prefix('pos/settings/plan')->name('ra.plan.')->group(function () {
    Route::get('/', [P::class, 'index'])->name('index');
    Route::post('/cancel', [P::class, 'cancel'])->middleware('throttle:10,1')->name('cancel');
    Route::post('/card', [P::class, 'card'])->middleware('throttle:10,1')->name('card');
    Route::get('/card/done', [P::class, 'cardDone'])->middleware('throttle:20,1')->name('card.done');
});
