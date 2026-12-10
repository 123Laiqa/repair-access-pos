<?php

use App\Http\Controllers\RaNewsletterController as N;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('pos/marketing/newsletter')->name('ra.newsletter.')->group(function () {
    Route::get('/', [N::class, 'index'])->name('index');
    Route::get('/export', [N::class, 'export'])->middleware('throttle:10,1')->name('export');
    Route::post('/subscribers/{id}/unsubscribe', [N::class, 'unsubscribeOne'])->whereNumber('id')->name('unsubscribe');
    Route::get('/compose', [N::class, 'compose'])->name('compose');
    Route::post('/send', [N::class, 'send'])->middleware('throttle:5,1')->name('send');
    Route::post('/campaigns/{id}/resume', [N::class, 'resume'])->whereNumber('id')->middleware('throttle:10,1')->name('resume');
});
Route::middleware(['web', 'throttle:30,1'])->group(function () {
    Route::get('/newsletter/unsubscribe/{id}/{token}', [N::class, 'publicShow'])->whereNumber('id')->where('token', '[a-f0-9]{64}');
    // One-click unsubscribe (RFC 8058) posts here without a CSRF token.
    Route::post('/newsletter/unsubscribe/{id}/{token}', [N::class, 'publicUnsubscribe'])->whereNumber('id')->where('token', '[a-f0-9]{64}')
        ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class]);
});
