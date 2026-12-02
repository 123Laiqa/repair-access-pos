<?php

use App\Http\Controllers\RaPlatformStoreController as S;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/pos/online-platforms', [S::class, 'index'])->name('ra.store');
    Route::post('/pos/online-platforms/{id}/buy', [S::class, 'buy'])->whereNumber('id')->middleware('throttle:10,1')->name('ra.store.buy');
    Route::get('/admin/online-platforms', [S::class, 'adminIndex'])->name('ra.admin.store');
    Route::post('/admin/online-platforms/{id}', [S::class, 'adminUpdate'])->whereNumber('id')->name('ra.admin.store.update');
});
Route::post('/payments/platform/stripe/webhook', [S::class, 'webhook'])->withoutMiddleware([ValidateCsrfToken::class])
    ->middleware('throttle:120,1')->name('ra.store.webhook');
