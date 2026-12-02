<?php
\Illuminate\Support\Facades\Route::middleware('auth')->delete('/pos/branches/{branchId}/permanent', [\App\Http\Controllers\RaBranchPermanentDeleteController::class, 'destroy'])->whereNumber('branchId')->name('ra.branches.permanent');
