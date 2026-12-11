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
});
