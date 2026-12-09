<?php

use App\Http\Controllers\RaDispatchCutoffController as C;
use Illuminate\Support\Facades\Route;

// Online order dispatch cut-offs, working calendar and closures.
Route::middleware(['auth', 'throttle:60,1'])->prefix('pos/dispatch-cutoffs')->name('ra.dispatch-cutoffs.')->group(function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::post('/', [C::class, 'save'])->name('save');
    Route::post('/closures', [C::class, 'addClosure'])->name('closures.add');
    Route::post('/closures/remove', [C::class, 'removeClosure'])->name('closures.remove');
    Route::get('/preview', [C::class, 'preview'])->name('preview');
});
