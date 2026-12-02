<?php

use App\Http\Controllers\RaRecordFilesController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('pos/record-spreadsheets/{domain}')
    ->whereIn('domain', ['repairs', 'trade-ins'])->name('ra.record-files.')
    ->controller(RaRecordFilesController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/template/{format}', 'template')->whereIn('format', ['csv','xls','xlsx'])->name('template');
        Route::get('/export', 'export')->name('export');
        Route::post('/columns', 'columns')->name('columns');
        Route::post('/confirm', 'confirm')->name('confirm');
        Route::post('/preview', 'preview')->name('preview');
    });
