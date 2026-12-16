<?php

use App\Http\Controllers\RaSwitchImportController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('pos/switch-import')->name('ra.switch.')->controller(RaSwitchImportController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/template/{kind}', 'template')->whereIn('kind', ['customers', 'tickets', 'products', 'invoices'])->name('template');
    Route::post('/', 'upload')->middleware('throttle:20,1')->name('upload');
    Route::get('/invoices', 'invoices')->name('invoices');
    Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    Route::post('/{id}/mapping', 'mapping')->whereNumber('id')->name('mapping');
    Route::post('/{id}/confirm', 'confirm')->whereNumber('id')->middleware('throttle:10,1')->name('confirm');
    Route::post('/{id}/discard', 'discard')->whereNumber('id')->name('discard');
});
