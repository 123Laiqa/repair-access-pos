<?php
use Illuminate\Support\Facades\Route;
Route::middleware('auth')->get(
    '/pos/repairs/{id}/financial-reconciliation',
    [\App\Http\Controllers\RaW90RepairFinancialReviewController::class, 'show']
)->whereNumber('id')->name('ra.w90.repair_financial_review.show');
