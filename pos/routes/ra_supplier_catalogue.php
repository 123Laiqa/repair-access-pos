<?php

use App\Http\Controllers\RaSupplierCatalogueController as C;
use Illuminate\Support\Facades\Route;

// Parts supplier catalogue (16 Dec 2026). Behind RA_SUPPLIER_CATALOGUE, off by default.
Route::middleware('auth')->group(function () {
    Route::get('/pos/supplier-catalogue', [C::class, 'index'])->name('ra.supplier-catalogue.index');
    Route::post('/pos/supplier-catalogue/import', [C::class, 'upload'])->middleware('throttle:20,1')->name('ra.supplier-catalogue.upload');
    Route::get('/pos/supplier-catalogue/import/{token}', [C::class, 'preview'])->name('ra.supplier-catalogue.preview');
    Route::post('/pos/supplier-catalogue/import/{token}', [C::class, 'apply'])->name('ra.supplier-catalogue.apply');
    Route::post('/pos/supplier-catalogue/feed/{supplier}', [C::class, 'feed'])->whereNumber('supplier')->middleware('throttle:10,1')->name('ra.supplier-catalogue.feed');
    Route::post('/pos/supplier-catalogue/order', [C::class, 'order'])->name('ra.supplier-catalogue.order');
});
