<?php

use App\Http\Controllers\RaStockFileController;
use Illuminate\Support\Facades\Route;

Route::prefix('pos/inventory/files')->name('ra.stock-files.')->controller(RaStockFileController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/template/{format}', 'template')->name('template')->whereIn('format', ['csv','xls','xlsx']);
    Route::get('/export', 'export')->name('export');
    Route::get('/receipts/{batch}/{format}', 'downloadReceipt')->whereUuid('batch')->whereIn('format',['csv','xls','xlsx'])->name('receipt');
    Route::post('/columns', 'columns')->name('columns');
    Route::post('/preview', 'preview')->name('preview');
    Route::post('/confirm', 'confirm')->name('confirm');
});

require __DIR__.'/ra_record_files.php';
require __DIR__.'/ra_supplier_files.php';
