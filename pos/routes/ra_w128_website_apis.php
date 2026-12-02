<?php
\Illuminate\Support\Facades\Route::middleware('auth')->prefix('admin/website-apis')->name('ra.w128.apis.')->group(function () {
    \Illuminate\Support\Facades\Route::get('/', [\App\Http\Controllers\RaW128WebsiteApiAdminController::class, 'index'])->name('index');
    \Illuminate\Support\Facades\Route::post('/issue', [\App\Http\Controllers\RaW128WebsiteApiAdminController::class, 'issue'])->name('issue');
    \Illuminate\Support\Facades\Route::post('/{clientId}/revoke', [\App\Http\Controllers\RaW128WebsiteApiAdminController::class, 'revoke'])->whereNumber('clientId')->name('revoke');
});
