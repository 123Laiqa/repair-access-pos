<?php
// 0427 / 0438: Super Admin stock drafts → chosen branches after an exact-preview confirmation. Flag: RA_STOCK_DRAFTS_ENABLED.
use App\Http\Controllers\RaStockDraftController as S;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('admin/master-catalogue/stock-drafts')->group(function () {
    Route::get('/', [S::class, 'index'])->name('ra.stock-drafts');
    Route::post('/', [S::class, 'store'])->middleware('throttle:20,1')->name('ra.stock-drafts.store');
    Route::get('/{id}', [S::class, 'show'])->whereNumber('id')->name('ra.stock-drafts.show');
    Route::post('/{id}/apply', [S::class, 'apply'])->whereNumber('id')->middleware('throttle:20,1')->name('ra.stock-drafts.apply');
    Route::get('/receipts/{receipt}.csv', [S::class, 'receipt'])->whereUuid('receipt')->name('ra.stock-drafts.receipt');
    Route::post('/drive/key', [S::class, 'driveKey'])->middleware('throttle:10,1')->name('ra.stock-drafts.drive-key');
    Route::post('/drive/key/remove', [S::class, 'driveKeyRemove'])->name('ra.stock-drafts.drive-key-remove');
    Route::post('/drive/check', [S::class, 'driveCheck'])->middleware('throttle:6,1')->name('ra.stock-drafts.drive-check');
});

// Draft-only agent hand-off (no session). Off unless RA_STOCK_DRAFTS_AGENT_TOKEN_SHA256 and the Drive folder are set.
Route::post('api/v1/stock-drafts/agent', [S::class, 'agentStore'])->middleware('throttle:10,1')->name('ra.stock-drafts.agent');
