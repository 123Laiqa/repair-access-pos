<?php

use App\Http\Controllers\RaPosUpdatesController as C;
use Illuminate\Support\Facades\Route;

// One-click POS updates (18 Dec brief). Behind RA_POS_UPDATES, off by default.
Route::middleware('auth')->group(function () {
    Route::get('/pos/update', [C::class, 'show'])->name('ra.pos-update');
    Route::post('/pos/update', [C::class, 'run'])->middleware('throttle:10,1')->name('ra.pos-update.run');
    Route::post('/pos/update/roll-back', [C::class, 'rollBack'])->middleware('throttle:10,1')->name('ra.pos-update.rollback');
    Route::get('/admin/pos-releases', [C::class, 'admin_index'])->name('ra.admin.pos-releases');
    Route::post('/admin/pos-releases', [C::class, 'admin_store'])->name('ra.admin.pos-releases.store');
    Route::post('/admin/pos-releases/{id}/publish', [C::class, 'admin_publish'])->whereNumber('id')->name('ra.admin.pos-releases.publish');
    Route::post('/admin/pos-releases/{id}/withdraw', [C::class, 'admin_withdraw'])->whereNumber('id')->name('ra.admin.pos-releases.withdraw');
});
