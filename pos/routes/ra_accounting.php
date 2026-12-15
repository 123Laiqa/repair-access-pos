<?php

use App\Http\Controllers\RaAccountingController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->controller(RaAccountingController::class)->prefix('/pos/settings/accounting')->group(function () {
    Route::get('/', 'index')->name('ra.accounting.index');
    Route::post('/connect', 'connect')->middleware('throttle:10,1,ra-accounting')->name('ra.accounting.connect');
    Route::post('/mappings', 'mappings')->name('ra.accounting.mappings');
    Route::post('/sync', 'sync')->middleware('throttle:10,1,ra-accounting-sync')->name('ra.accounting.sync');
    Route::post('/status', 'status')->name('ra.accounting.status');
    Route::get('/sage/start', 'sageStart')->middleware('throttle:10,1,ra-accounting-sage')->name('ra.accounting.sage.start');
    Route::get('/sage/callback', 'sageCallback')->middleware('throttle:10,1,ra-accounting-sage')->name('ra.accounting.sage.callback');
});
