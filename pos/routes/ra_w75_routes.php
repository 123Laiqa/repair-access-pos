<?php
// W75 owner-only read-only financial sale impact; action never posts/approves/voids.
\Illuminate\Support\Facades\Route::middleware('auth')->get(
    '/pos/financial/void-impact/{id}',
    [\App\Http\Controllers\RaW75VoidReviewController::class, 'show']
)->whereNumber('id')->name('ra.financial.void-impact');
