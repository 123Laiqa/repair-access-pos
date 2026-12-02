<?php
use Illuminate\Support\Facades\Route;
Route::middleware(['web','auth'])->get('/pos/repairs/{id}/readiness-diagnostic',
    [\App\Http\Controllers\RaW142RepairReadinessController::class, 'show'])
    ->whereNumber('id')->name('ra.w142.readiness.show');
