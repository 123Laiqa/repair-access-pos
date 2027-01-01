<?php

use App\Http\Controllers\CrmSuperAdminHandoffController as C;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:10,1'])->group(function () {
    Route::get('/crm-super-admin', [C::class, 'index'])->name('crm.super-admin');
    Route::post('/crm-super-admin', [C::class, 'issue'])->name('crm.super-admin.issue');
});
