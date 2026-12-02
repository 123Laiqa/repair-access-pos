<?php
\Illuminate\Support\Facades\Route::middleware('auth')
    ->get('/pos/repairs/{id}/settlement-readiness', [\App\Http\Controllers\RaW86RepairSettlementController::class, 'show'])
    ->whereNumber('id')->name('ra.w86.repair_settlement.show');
