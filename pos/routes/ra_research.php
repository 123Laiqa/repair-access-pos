<?php

use App\Http\Controllers\RaResearchController as C;
use Illuminate\Support\Facades\Route;

// Research tools (19 Dec). Behind RA_RESEARCH_TOOLS, off by default. Official APIs only, no scraping.
// Super Admin uses /admin/research; shops use /pos/research with their own app keys and accounts.
foreach (['admin' => 'ra.admin.research', 'pos' => 'ra.research'] as $base => $name) {
    Route::middleware('auth')->prefix($base.'/research')->controller(C::class)->name($name)->group(function () {
        Route::get('/', 'index')->middleware('throttle:30,1,ra-research');
        Route::post('/apps/{provider}', 'saveApp')->whereIn('provider', ['meta', 'tiktok'])->name('.app');
        Route::get('/meta/connect', 'connectMeta')->name('.meta.connect');
        Route::get('/meta/callback', 'metaCallback')->middleware('throttle:10,1')->name('.meta.callback');
        Route::post('/{provider}/disconnect', 'disconnect')->whereIn('provider', ['meta', 'tiktok'])->name('.disconnect');
    });
}
