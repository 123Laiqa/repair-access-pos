<?php
// POS "App dashboard": SPT Manchester's app admin. Flags: RA_SPT_DASHBOARD_ENABLED (off), RA_SPT_WRITES_ENABLED (off) for the POST actions.
use App\Http\Controllers\RaSptDashboardController as S;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:120,1'])->prefix('pos/app-management/spt')->group(function () {
    Route::get('/', [S::class, 'show'])->name('ra.spt');
    Route::get('/support-tickets/{id}', [S::class, 'ticket'])->where('id', '[a-f0-9]{24}')->name('ra.spt.ticket');
    Route::get('/copy-to-pos', [S::class, 'copy'])->name('ra.spt.copy');
    Route::post('/copy-to-pos/{step}', [S::class, 'copyStep'])->where('step', 'preview|apply|undo')->middleware('throttle:30,1')->name('ra.spt.copy.step');
    Route::get('/sync', [S::class, 'sync'])->name('ra.spt.sync');
    Route::post('/sync/{step}', [S::class, 'syncStep'])->where('step', 'now|decide')->middleware('throttle:30,1')->name('ra.spt.sync.step');
    Route::get('/website', [S::class, 'website'])->name('ra.spt.website');
    Route::post('/website/{step}', [S::class, 'websiteStep'])->where('step', 'sections|switch|undo')->middleware('throttle:20,1')->name('ra.spt.website.step');
    Route::get('/part-views', [S::class, 'partViews'])->name('ra.spt.part-views');
    Route::get('/{section}', [S::class, 'show'])->where('section', '[a-z-]+')->name('ra.spt.page');
    Route::post('/do/{action}/{id?}', [S::class, 'change'])->where(['action' => '[a-z-]+', 'id' => '[a-f0-9]{24}'])->middleware('throttle:30,1')->name('ra.spt.do');
});

// Read by SPT's own website scripts (spt-live.php, spt-apply.php): section switches and a confirmed switch request.
Route::get('/pos/spt-site/settings.json', function () {
    abort_unless(\App\Services\Spt\RaSptWebsite::available() && \App\Services\Spt\RaSptWebsite::shop(), 404);
    return response()->json(\App\Services\Spt\RaSptWebsite::publicSettings())->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
})->middleware('throttle:120,1')->name('ra.spt.site-settings');

// SPT's own website says which part was opened: the body is its SKU and nothing else. No session, no cookie, and the answer never says whether it counted.
Route::post('/pos/spt-site/part-view', function (\Illuminate\Http\Request $r) {
    app(\App\Services\Spt\RaSptPartViews::class)->record(mb_substr(mb_scrub($r->getContent()), 0, 80), $r->headers->get('Origin'));
    $o = \App\Services\Spt\RaSptPartViews::ORIGINS; // the website may read "received", so it can send a lost view again
    return response()->noContent()->withHeaders(['Cache-Control' => 'no-store', 'Vary' => 'Origin', 'Access-Control-Allow-Origin' => in_array($r->headers->get('Origin'), $o, true) ? $r->headers->get('Origin') : $o[0]]);
})->withoutMiddleware('web')->middleware('throttle:300,1')->name('ra.spt.part-view');
