<?php
use Illuminate\Support\Facades\Route;
Route::middleware('auth')->get('/pos/repairs/{id}/settlement-blockers', [\App\Http\Controllers\RaW93RepairSettlementBlockersController::class,'show'])->whereNumber('id')->name('ra.w93.repair_settlement_blockers.show');
