<?php
\Illuminate\Support\Facades\Route::middleware('auth')->get('/pos/repairs/{id}/lifecycle', [\App\Http\Controllers\RaW81RepairLifecycleController::class,'show'])
    ->whereNumber('id')->name('ra.repair_lifecycle.show');
