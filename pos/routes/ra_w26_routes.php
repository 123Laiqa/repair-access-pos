<?php
\Illuminate\Support\Facades\Route::middleware('auth')->group(function(){
 \Illuminate\Support\Facades\Route::get('/pos/wholesale/apply',[\App\Http\Controllers\RaWholesaleApplicationsController::class,'index'])->name('ra.wholesale.application');
 \Illuminate\Support\Facades\Route::post('/pos/wholesale/apply',[\App\Http\Controllers\RaWholesaleApplicationsController::class,'submit'])->name('ra.wholesale.application.submit');
 \Illuminate\Support\Facades\Route::get('/admin/wholesale/applications',[\App\Http\Controllers\RaWholesaleApplicationsController::class,'queue'])->name('ra.wholesale.admin');
 \Illuminate\Support\Facades\Route::post('/admin/wholesale/applications/{id}/decision',[\App\Http\Controllers\RaWholesaleApplicationsController::class,'decide'])->whereNumber('id')->name('ra.wholesale.admin.decide');
});
