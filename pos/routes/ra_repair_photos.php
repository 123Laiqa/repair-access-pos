<?php

use App\Http\Controllers\RaRepairPhotosController as C;
use Illuminate\Support\Facades\Route;

// Device photos on repair tickets (16 Dec 2026). Behind RA_REPAIR_PHOTOS, off by default.
Route::middleware('auth')->group(function () {
    Route::get('/pos/repairs/{id}/photos', [C::class, 'index'])->whereNumber('id')->name('ra.photos.repair');
    Route::post('/pos/repairs/{id}/photos', [C::class, 'store'])->whereNumber('id')->middleware('throttle:30,1')->name('ra.photos.store');
    Route::get('/pos/repairs/{id}/photos/{photo}', [C::class, 'show'])->whereNumber(['id', 'photo'])->name('ra.photos.show');
    Route::delete('/pos/repairs/{id}/photos/{photo}', [C::class, 'destroy'])->whereNumber(['id', 'photo'])->name('ra.photos.destroy');
});
