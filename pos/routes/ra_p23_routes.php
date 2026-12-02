<?php
\Illuminate\Support\Facades\Route::middleware('auth')->get('/pos/procurement-operations',[\App\Http\Controllers\RaProcurementOverviewController::class,'index'])->name('ra.procurement.overview');
