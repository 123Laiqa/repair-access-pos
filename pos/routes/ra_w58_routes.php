<?php
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
    \Illuminate\Support\Facades\Route::get('/admin/wholesale/launch-readiness',[\App\Http\Controllers\RaWholesaleLaunchReadinessController::class,'index'])->name('ra.wholesale.launch.admin');
});
