<?php
// W76 owner-only, scoped, GET-only financial return/refund reconciliation. No mutations.
\Illuminate\Support\Facades\Route::middleware('auth')->get('/pos/financial/conflicts/{id}', [\App\Http\Controllers\RaW76FinancialConflictController::class, 'show'])->whereNumber('id')->name('ra.financial.conflicts');
