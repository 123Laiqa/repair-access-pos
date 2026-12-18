<?php

use App\Http\Controllers\RaGoogleCalendarController as C;
use Illuminate\Support\Facades\Route;

// Competitor gaps batch 10 (15 Dec 2026). Off unless RA_GOOGLE_CALENDAR=true and the Google OAuth client is set.
Route::middleware('auth')->group(function () {
    Route::get('/pos/google-calendar', [C::class, 'index'])->name('ra.google-calendar');
    Route::get('/pos/google-calendar/callback', [C::class, 'callback'])->middleware('throttle:10,1')->name('ra.google-calendar.callback');
    Route::post('/pos/google-calendar/{branch}/connect', [C::class, 'start'])->whereNumber('branch')->middleware('throttle:10,1')->name('ra.google-calendar.connect');
    Route::post('/pos/google-calendar/{branch}/calendar', [C::class, 'calendar'])->whereNumber('branch')->name('ra.google-calendar.calendar');
    Route::post('/pos/google-calendar/{branch}/{action}', [C::class, 'action'])->whereNumber('branch')->whereIn('action', ['sync', 'pause', 'resume', 'disconnect', 'read-on', 'read-off'])
        ->middleware('throttle:10,1')->name('ra.google-calendar.action');
});
