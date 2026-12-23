<?php

use App\Http\Controllers\RaStaffCommissionsController as C;
use Illuminate\Support\Facades\Route;

// Staff sales commissions. Gated per shop by the staff-commissions switch (off by default).
Route::middleware(['auth', 'throttle:60,1'])->prefix('pos/commissions')->name('ra.staff-commissions.')->group(function () {
    Route::get('/rules', [C::class, 'rules'])->name('rules');
    Route::post('/rules', [C::class, 'saveRule'])->name('rules.save');
    Route::post('/rules/{rule}/end', [C::class, 'endRule'])->whereNumber('rule')->name('rules.end');
    Route::get('/report', [C::class, 'report'])->name('report');
});
