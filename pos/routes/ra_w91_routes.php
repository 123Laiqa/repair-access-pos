<?php
use Illuminate\Support\Facades\Route;
Route::middleware('auth')->get('/pos/repair-review', [\App\Http\Controllers\RaW91RepairReviewHubController::class,'index'])->name('ra.w91.repair_review.index');
