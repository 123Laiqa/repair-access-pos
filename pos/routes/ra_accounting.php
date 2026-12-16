<?php

use App\Http\Controllers\RaAccountingController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->controller(RaAccountingController::class)->prefix('/pos/settings/accounting')->group(function () {
    Route::get('/', 'index')->name('ra.accounting.index');
    Route::post('/connect', 'connect')->middleware('throttle:10,1,ra-accounting')->name('ra.accounting.connect');
    Route::post('/mappings', 'mappings')->name('ra.accounting.mappings');
    Route::post('/sync', 'sync')->middleware('throttle:10,1,ra-accounting-sync')->name('ra.accounting.sync');
    Route::post('/status', 'status')->name('ra.accounting.status');
    foreach (['sage', 'xero', 'quickbooks'] as $provider) {
        Route::get('/' . $provider . '/start', 'oauthStart')->defaults('provider', $provider)->middleware('throttle:10,1,ra-accounting-' . $provider)->name('ra.accounting.' . $provider . '.start');
        Route::get('/' . $provider . '/callback', 'oauthCallback')->defaults('provider', $provider)->middleware('throttle:10,1,ra-accounting-' . $provider)->name('ra.accounting.' . $provider . '.callback');
    }
});
