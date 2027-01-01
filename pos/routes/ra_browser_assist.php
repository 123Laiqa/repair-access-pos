<?php

use App\Http\Controllers\RaBrowserAssistApiController as A;
use App\Http\Controllers\RaBrowserAssistController as C;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// Browser assist (19 Dec). Behind RA_BROWSER_ASSIST, off by default; every route 404s while off.
// Shops use /pos/browser-assist; Super Admin uses /admin/browser-assist (the operator portal only serves admin/*).
foreach (['pos' => 'ra.browser_assist', 'admin' => 'ra.admin.browser_assist'] as $base => $name) {
    Route::middleware('auth')->controller(C::class)->prefix($base.'/browser-assist')->name($name)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'create')->middleware('throttle:10,1,ra-browser-assist-create')->name('.create');
        Route::post('/settings', 'settings')->name('.settings');
        Route::get('/{id}', 'show')->whereNumber('id')->name('.show');
        Route::get('/{id}/state', 'state')->whereNumber('id')->middleware('throttle:120,1,ra-browser-assist-state')->name('.state');
        Route::post('/{id}/command', 'command')->whereNumber('id')->middleware('throttle:60,1,ra-browser-assist-command')->name('.command');
        Route::post('/{id}/end', 'end')->whereNumber('id')->name('.end');
    });
}

// The customer's Chrome extension (one-time code, then a device token) and the Repair Agent worker (server-only token).
Route::prefix('api/v1/browser-assist')->withoutMiddleware([ValidateCsrfToken::class])->controller(A::class)->group(function () {
    Route::post('pair', 'pair')->middleware('throttle:10,1,ra-browser-assist-pair');
    Route::middleware('throttle:240,1,ra-browser-assist-device')->group(function () {
        Route::get('state', 'state');
        Route::post('consent', 'consent');
        Route::post('frame', 'frame');
        Route::get('commands', 'commands');
        Route::post('commands/{id}/result', 'result')->whereNumber('id');
        Route::post('end', 'end');
    });
    Route::middleware('throttle:120,1,ra-browser-assist-ai')->group(function () {
        Route::get('ai/moves', 'aiMoves');
        Route::get('ai/sessions/{id}', 'aiState')->whereNumber('id');
        Route::post('ai/sessions/{id}/commands', 'aiCommand')->whereNumber('id');
    });
});

Route::post('pos/browser-assist/eva', [\App\Http\Controllers\EvaBrowserController::class, 'approve'])
    ->middleware(['auth','throttle:10,1,ra-eva-approve'])->name('ra.browser_assist.eva');
Route::post('api/v1/browser-assist/eva/{op}', [\App\Http\Controllers\EvaBrowserController::class, 'device'])
    ->whereIn('op', ['pair','run','finish','stop'])->withoutMiddleware([ValidateCsrfToken::class])
    ->middleware('throttle:30,1,ra-eva-device');
