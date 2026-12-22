<?php

use App\Http\Controllers\RaShopMoveController as C;
use Illuminate\Support\Facades\Route;

// Moving over from another POS. Behind RA_SHOP_MOVE, off by default; every page 404s while off.
Route::middleware('auth')->controller(C::class)->group(function () {
    Route::get('/pos/move', 'index')->name('ra.move');
    Route::post('/pos/move', 'start')->middleware('throttle:10,1,ra-move-start')->name('ra.move.start');
    Route::post('/pos/move/share', 'share')->middleware('throttle:10,1,ra-move-share')->name('ra.move.share');
    Route::post('/pos/move/agent', 'agent')->middleware('throttle:20,1,ra-move-agent')->name('ra.move.agent');
    Route::post('/pos/move/unshare', 'unshare')->name('ra.move.unshare');
    Route::post('/pos/move/layout', 'layout')->middleware('throttle:20,1,ra-move-layout')->name('ra.move.layout');
    Route::post('/pos/move/finish', 'finish')->name('ra.move.finish');
    Route::get('/admin/moves', 'admin')->name('ra.admin.moves');
});
