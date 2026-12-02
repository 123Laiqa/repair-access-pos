<?php
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->group(function(){
    \Illuminate\Support\Facades\Route::get('/pos/customer-devices', [\App\Http\Controllers\RaCustomerDeviceRegistryController::class,'index'])->name('ra.w101.devices.index');
    \Illuminate\Support\Facades\Route::post('/pos/customer-devices', [\App\Http\Controllers\RaCustomerDeviceRegistryController::class,'store'])->name('ra.w101.devices.store');
    \Illuminate\Support\Facades\Route::get('/pos/customer-devices/{id}', [\App\Http\Controllers\RaCustomerDeviceRegistryController::class,'show'])->whereNumber('id')->name('ra.w101.devices.show');
    \Illuminate\Support\Facades\Route::patch('/pos/customer-devices/{id}', [\App\Http\Controllers\RaCustomerDeviceRegistryController::class,'update'])->whereNumber('id')->name('ra.w101.devices.update');
    \Illuminate\Support\Facades\Route::post('/pos/customer-devices/{id}/toggle', [\App\Http\Controllers\RaCustomerDeviceRegistryController::class,'toggle'])->whereNumber('id')->name('ra.w101.devices.toggle');
});
