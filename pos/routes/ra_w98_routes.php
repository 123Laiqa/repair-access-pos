<?php
use Illuminate\Support\Facades\Route;
Route::middleware('auth')->get('/pos/repair-operations',[\App\Http\Controllers\RaW98RepairOperationsController::class,'show'])->name('ra.w98.operations.index');
Route::middleware('auth')->get('/pos/repair-operations/{tool}',[\App\Http\Controllers\RaW98RepairOperationsController::class,'show'])->where('tool','[a-z-]+')->name('ra.w98.operations.show');
