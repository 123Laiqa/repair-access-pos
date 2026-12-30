<?php

use App\Http\Controllers\RaTradeConditionController;
use App\Http\Controllers\RaSellValuationController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('pos/catalog-manager/sell')->group(function () {
    Route::get('/{id}/edit', [RaSellValuationController::class, 'edit'])->whereNumber('id')->name('ra.sell.edit');
    Route::prefix('conditions')->name('ra.sell.conditions.')->controller(RaTradeConditionController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::match(['get','post'],'/review-keys','reviewKeys')->name('keys');
        Route::get('/create', 'create')->name('create');
        Route::get('/options', 'options')->name('options');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}/edit', 'edit')->whereNumber('id')->name('edit');
        Route::patch('/{id}', 'update')->whereNumber('id')->name('update');
        Route::post('/{id}/archive', 'archive')->whereNumber('id')->name('archive');
        Route::get('/unmatched/{id}', [RaSellValuationController::class, 'remap'])->whereNumber('id')->name('remap');
        Route::post('/unmatched/{id}', [RaSellValuationController::class, 'resolveUnmapped'])->whereNumber('id')->name('resolve-unmapped');
        Route::post('/conflicts/{key}/resolve', 'resolve')->where('key', '[a-f0-9]{64}')->name('resolve');
    });
});
