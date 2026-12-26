<?php

use App\Http\Controllers\RaTestDataClearController as C;
use Illuminate\Support\Facades\Route;

// Super Admin → Clear test data (owner's request, 26 Dec 2026).
Route::middleware(['web', 'auth'])->prefix('admin/clear-test-data')->group(function () {
    Route::get('/', [C::class, 'index'])->name('ra.admin.clear-test-data');
    Route::get('/{shop}', [C::class, 'show'])->whereNumber('shop')->name('ra.admin.clear-test-data.show');
    Route::post('/{shop}', [C::class, 'clear'])->whereNumber('shop')->middleware('throttle:6,1')->name('ra.admin.clear-test-data.clear');
    Route::post('/{clear}/put-back', [C::class, 'undo'])->whereNumber('clear')->middleware('throttle:6,1')->name('ra.admin.clear-test-data.undo');
});
