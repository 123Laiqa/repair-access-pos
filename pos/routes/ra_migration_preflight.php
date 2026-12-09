<?php

use App\Http\Controllers\RaMigrationPreflightController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('pos/migration')->name('ra.migration.')->controller(RaMigrationPreflightController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/template/{kind}', 'template')->whereIn('kind', ['customers', 'catalogue', 'stock', 'repairs', 'transactions'])->name('template');
    Route::post('/preview', 'preview')->middleware('throttle:10,1')->name('preview');
});
