<?php

use App\Http\Controllers\RaStockToolsController as C;
use Illuminate\Support\Facades\Route;

// Stock tools (stock-tools switch, off by default).
Route::middleware(['auth', 'throttle:120,1,ra-stock-tools'])->prefix('pos/stock-tools')->name('ra.stock-tools.')->group(function () {
    Route::get('/adjust', [C::class, 'adjust'])->name('adjust');
    Route::get('/find', [C::class, 'find'])->name('find');
    Route::post('/review', [C::class, 'review'])->name('review');
    Route::post('/adjust', [C::class, 'save'])->name('save');
    Route::get('/changes', [C::class, 'changes'])->name('changes');
    Route::get('/places', [C::class, 'places'])->name('places');
    Route::post('/places', [C::class, 'addPlace'])->name('places.add');
    Route::post('/places/move', [C::class, 'movePlace'])->name('places.move');
    Route::post('/places/{id}/delete', [C::class, 'deletePlace'])->whereNumber('id')->name('places.delete');
    Route::post('/columns', [C::class, 'columns'])->name('columns');
    Route::get('/refurb', [C::class, 'batches'])->name('batches');
    Route::post('/refurb', [C::class, 'createBatch'])->name('batches.create');
    Route::get('/refurb/{id}', [C::class, 'batch'])->whereNumber('id')->name('batch');
    Route::post('/refurb/{id}/devices', [C::class, 'addDevices'])->whereNumber('id')->name('batch.add');
});
