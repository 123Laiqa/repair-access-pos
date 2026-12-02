<?php
use Illuminate\Support\Facades\Route;
Route::middleware('auth')->get('/pos/repairs/{id}/evidence-reconciliation',[\App\Http\Controllers\RaW97RepairEvidenceReconciliationController::class,'show'])->whereNumber('id')->name('ra.w97.evidence_reconciliation.show');
