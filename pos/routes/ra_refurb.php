<?php

use App\Http\Controllers\RaRefurbController as C;
use Illuminate\Support\Facades\Route;

// Refurbishment and grading (16 Dec 2026). Behind RA_REFURB, off by default.
Route::middleware('auth')->group(function () {
    Route::get('/pos/refurb', [C::class, 'index'])->name('ra.refurb.index');
    Route::post('/pos/refurb', [C::class, 'store'])->name('ra.refurb.store');
    Route::get('/pos/refurb/{id}', [C::class, 'show'])->whereNumber('id')->name('ra.refurb.show');
    foreach (['checks', 'wipe', 'part', 'grade', 'release', 'scrap'] as $step) {
        Route::post("/pos/refurb/{id}/{$step}", [C::class, $step])->whereNumber('id')->name("ra.refurb.{$step}");
    }
});
