<?php

use App\Http\Controllers\RaEnomController as E;
use Illuminate\Support\Facades\Route;

// Super admin: eNom reseller connection (controller rechecks the role; nothing is sent while RA_ENOM_ENABLED is off).
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/admin/enom', [E::class, 'index'])->name('ra.admin.enom');
    Route::post('/admin/enom', [E::class, 'save'])->middleware('throttle:10,1')->name('ra.admin.enom.save');
    Route::post('/admin/enom/verify', [E::class, 'verify'])->middleware('throttle:6,1')->name('ra.admin.enom.verify');
    Route::post('/admin/enom/authorise', [E::class, 'authorise'])->middleware('throttle:6,1')->name('ra.admin.enom.authorise');
});
