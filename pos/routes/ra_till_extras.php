<?php

use App\Http\Controllers\RaTillExtrasController as C;
use Illuminate\Support\Facades\Route;

// Till lines with no stock (till-extras switch, off by default).
Route::middleware(['auth', 'throttle:120,1,ra-till-extras'])->group(function () {
    Route::post('/pos/checkout/extras', [C::class, 'add'])->name('ra.till.add');
    Route::get('/pos/checkout/extras/repair', [C::class, 'repair'])->name('ra.till.repair');
    Route::get('/pos/checkout/jobs', [C::class, 'jobs'])->name('ra.till.jobs');
    Route::post('/pos/checkout/jobs/{extra}', [C::class, 'updateJob'])->whereNumber('extra')->name('ra.till.jobs.update');
    Route::get('/pos/checkout/quick-items', [C::class, 'quickItems'])->name('ra.till.quick');
    Route::post('/pos/checkout/quick-items/{item?}', [C::class, 'saveQuick'])->whereNumber('item')->name('ra.till.quick.save');
    Route::delete('/pos/checkout/quick-items/{item}', [C::class, 'removeQuick'])->whereNumber('item')->name('ra.till.quick.remove');
});
