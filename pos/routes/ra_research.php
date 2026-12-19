<?php

use App\Http\Controllers\RaResearchController as C;
use Illuminate\Support\Facades\Route;

// Super Admin research tools (19 Dec). Behind RA_RESEARCH_TOOLS, off by default. Official APIs only, no scraping.
Route::middleware('auth')->prefix('admin/research')->controller(C::class)->name('ra.admin.research')->group(function () {
    Route::get('/', 'index')->middleware('throttle:30,1,ra-research');
    Route::post('/apps/{provider}', 'saveApp')->whereIn('provider', ['meta', 'tiktok'])->name('.app');
    Route::get('/meta/connect', 'connectMeta')->name('.meta.connect');
    Route::get('/meta/callback', 'metaCallback')->middleware('throttle:10,1')->name('.meta.callback');
    Route::post('/{provider}/disconnect', 'disconnect')->whereIn('provider', ['meta', 'tiktok'])->name('.disconnect');
});
