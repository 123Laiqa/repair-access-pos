<?php

use App\Http\Controllers\RaSupplierFileController;
use Illuminate\Support\Facades\Route;

Route::prefix('pos/inventory/files/new-products')->name('ra.supplier-files.')->controller(RaSupplierFileController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/template/{format}', 'template')->whereIn('format', ['csv','xls','xlsx'])->name('template');
    Route::get('/references', 'references')->name('references');
    Route::post('/columns', 'columns')->name('columns');
    Route::post('/preview', 'preview')->name('preview');
    Route::post('/confirm', 'confirm')->name('confirm');
});

Route::prefix('pos/catalogue/files/{kind}')->whereIn('kind', ['buy','accessories','repair','trade'])
    ->name('ra.catalog-files.')->controller(\App\Http\Controllers\RaCatalogueFileController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/template', 'template')->name('template');
        Route::get('/download', 'download')->name('download');
        Route::post('/columns', 'columns')->name('columns');
        Route::post('/preview', 'preview')->name('preview');
        Route::post('/apply', 'apply')->name('apply');
    });
