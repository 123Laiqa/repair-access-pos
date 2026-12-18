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
    Route::get('/{section}', [S::class, 'show'])->where('section', '[a-z-]+')->name('ra.spt.page');
    Route::post('/do/{action}/{id?}', [S::class, 'change'])->where(['action' => '[a-z-]+', 'id' => '[a-f0-9]{24}'])->middleware('throttle:30,1')->name('ra.spt.do');
});
