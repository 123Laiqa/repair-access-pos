<?php
// W77.2 readonly owner sale selector. Individual reviews remain W77 shop-scoped.
\Illuminate\Support\Facades\Route::middleware('auth')->get(
    '/pos/financial/clean-void',
    [\App\Http\Controllers\RaW772VoidMenuController::class, 'index']
)->name('ra.financial.clean-void.index');
