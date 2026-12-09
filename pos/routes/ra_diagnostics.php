<?php

use App\Http\Controllers\RaDiagnosticImportsController as C;
use Illuminate\Support\Facades\Route;

// Device diagnostics import. Gated per shop by the repair-diagnostics switch (off by default).
Route::middleware(['auth', 'throttle:60,1'])->prefix('pos/diagnostics')->name('ra.diagnostics.')->group(function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::post('/preview', [C::class, 'preview'])->name('preview');
    Route::post('/{id}/attach', [C::class, 'attach'])->whereNumber('id')->name('attach');
    Route::post('/{id}/discard', [C::class, 'discard'])->whereNumber('id')->name('discard');
    Route::get('/repairs/{repair}', [C::class, 'forRepair'])->whereNumber('repair')->name('repair');
});
