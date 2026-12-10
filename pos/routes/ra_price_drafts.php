<?php
// 1210 / 1249: Super Admin price drafts → one shop's prices. Flag: RA_PRICE_DRAFTS_ENABLED.
use App\Http\Controllers\RaPriceDraftController as P;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('admin/master-catalogue/price-drafts')->group(function () {
    Route::get('/', [P::class, 'index'])->name('ra.price-drafts');
    Route::post('/', [P::class, 'store'])->middleware('throttle:20,1')->name('ra.price-drafts.store');
    Route::get('/{id}', [P::class, 'show'])->whereNumber('id')->name('ra.price-drafts.show');
    Route::post('/{id}/apply', [P::class, 'apply'])->whereNumber('id')->middleware('throttle:20,1')->name('ra.price-drafts.apply');
});

// 1249: Super Admin stock preview by shop and branch (read-only; confirmation stays in the shop's Stock spreadsheets).
Route::middleware('auth')->prefix('admin/stock-preview')->controller(\App\Http\Controllers\RaAdminStockPreviewController::class)->group(function () {
    Route::get('/', 'index')->name('ra.admin.stock-preview');
    Route::post('/', 'preview')->middleware('throttle:20,1')->name('ra.admin.stock-preview.check');
    Route::get('/{token}/branch/{branch}.csv', 'branchFile')->where('token', '[A-Za-z0-9]{24}')->whereNumber('branch')->name('ra.admin.stock-preview.file');
});
