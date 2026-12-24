<?php

use App\Http\Controllers\RaVideosController as C;
use Illuminate\Support\Facades\Route;

// Video maker. Every address answers 404 for a shop that is not named in RA_VIDEO_MAKER_SHOPS.
Route::middleware('auth')->prefix('pos/videos')->controller(C::class)->name('ra.videos')->group(function () {
    Route::get('/', 'index')->middleware('throttle:60,1,ra-videos');
    Route::post('/', 'begin')->middleware('throttle:20,1,ra-videos-new')->name('.begin');
    Route::get('/{id}', 'state')->whereNumber('id')->middleware('throttle:90,1,ra-videos-state')->name('.state');
    Route::post('/{id}/link', 'link')->whereNumber('id')->middleware('throttle:20,1,ra-videos-link')->name('.link');
    Route::post('/{id}/final', 'piece')->whereNumber('id')->middleware('throttle:300,1,ra-videos-piece')->name('.piece');
    Route::get('/{id}/{kind}', 'file')->whereNumber('id')->whereIn('kind', ['clip', 'final'])->middleware('throttle:120,1,ra-videos-file')->name('.file');
    Route::post('/{id}/stars', 'stars')->whereNumber('id')->middleware('throttle:30,1,ra-videos-stars')->name('.stars');
    Route::delete('/{id}', 'delete')->whereNumber('id')->middleware('throttle:30,1,ra-videos-delete')->name('.delete');
});

// The phone's filming page, opened from the square code. No sign-in: the link itself works for 15 minutes and can only send one clip.
Route::prefix('pos/film')->controller(C::class)->group(function () {
    Route::get('/{secret}', 'film')->where('secret', '[A-Za-z0-9]{40}')->middleware('throttle:30,1,ra-film')->name('ra.film');
    Route::post('/{secret}', 'filmPiece')->where('secret', '[A-Za-z0-9]{40}')->middleware('throttle:300,1,ra-film-piece')->name('ra.film.piece');
});
