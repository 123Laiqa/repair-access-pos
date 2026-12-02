<?php
use App\Http\Controllers\RaWholesalePoReadinessController;
use Illuminate\Support\Facades\Route;
Route::middleware(['auth'])->get('/pos/wholesale/po-readiness',[RaWholesalePoReadinessController::class,'index'])->name('ra.wholesale.po.readiness');
